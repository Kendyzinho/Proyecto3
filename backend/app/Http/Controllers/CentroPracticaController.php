<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\CentroPractica;
use App\Models\Periodo;
use App\Models\RequerimientoCentro;
use App\Models\Supervisor;
use App\Models\User;
use App\Services\CuentaSupervisorService;
use App\Support\Rut;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CentroPracticaController extends Controller
{
    // Una práctica finalizada sigue ocupando el cupo de su período; solo cancelar lo libera.
    private const ESTADOS_QUE_OCUPAN_CUPO = ['confirmada', 'en_curso', 'finalizada'];
    private const ESTADOS_QUE_BLOQUEAN_BAJA = ['confirmada', 'en_curso'];
    private const ESTADOS_VISIBLES_EN_HISTORIAL = ['confirmada', 'en_curso', 'finalizada', 'cancelada'];

    public function index(Request $request): JsonResponse
    {
        $esCoordinadora = (bool) $request->user()?->gestionaPracticas();
        $query = $this->catalogQuery($esCoordinadora);

        if (!$esCoordinadora) {
            $this->restringirACentrosSeleccionables($query);
        }

        if ($request->filled('buscar')) {
            $term = trim($request->string('buscar')->toString());
            $query->where(fn (Builder $builder) => $builder
                ->where('nombre', 'like', "%{$term}%")
                ->orWhere('razon_social', 'like', "%{$term}%")
                ->orWhereRaw("REPLACE(rut, '.', '') like ?", ['%'.str_replace('.', '', $term).'%'])
                ->orWhereHas('supervisores', fn (Builder $supervisores) => $supervisores->where('nombre', 'like', "%{$term}%")));
        }

        if ($request->query('estado') === 'activo') {
            $query->whereNotNull('fecha_alta')->whereDate('fecha_alta', '<=', today())->where(fn (Builder $builder) => $builder
                ->whereNull('fecha_baja')->orWhereDate('fecha_baja', '>', today()))
                ->where(function (Builder $builder) {
                    $builder->where('es_interno', true)->orWhereHas('acuerdos', fn (Builder $acuerdos) => $this->acuerdoVigenteQuery($acuerdos));
                });
        } elseif ($request->query('estado') === 'propuesto') {
            $query->whereNull('fecha_baja')->where(fn (Builder $builder) => $builder
                ->whereNull('fecha_alta')->orWhereDate('fecha_alta', '>', today()));
        } elseif ($request->query('estado') === 'baja') {
            $query->whereNotNull('fecha_baja')->whereDate('fecha_baja', '<=', today());
        }

        $centros = $query->orderBy('razon_social')->get();
        $percepciones = $this->resumenPercepcionCentros($centros->pluck('id')->all());

        return response()->json(['data' => $centros->map(function (CentroPractica $centro) use ($esCoordinadora, $percepciones) {
            $data = $this->serializeCentro($centro, $esCoordinadora);
            $data['percepcion_centro'] = $percepciones[$centro->id] ?? ['promedio_estrellas' => null, 'respuestas' => 0];
            return $data;
        })]);
    }

    public function show(Request $request, CentroPractica $centroPractica): JsonResponse
    {
        $esCoordinadora = (bool) $request->user()?->gestionaPracticas();
        $query = $this->catalogQuery($esCoordinadora)->whereKey($centroPractica->id);
        if (!$esCoordinadora) {
            $this->restringirACentrosSeleccionables($query);
        }

        return response()->json(['data' => $this->serializeCentro($query->firstOrFail(), $esCoordinadora, $esCoordinadora)]);
    }

    public function areas(): JsonResponse
    {
        return response()->json(['data' => Area::query()->whereNull('fecha_baja')->orderBy('nombre')->get(['id', 'nombre'])]);
    }

    public function storeArea(Request $request): JsonResponse
    {
        $this->requireCoordinator($request);
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255', Rule::unique('areas', 'nombre')],
        ]);
        $area = Area::create(['nombre' => trim($data['nombre'])]);

        return response()->json(['data' => $area->only(['id', 'nombre'])], 201);
    }

    public function periodos(): JsonResponse
    {
        return response()->json(['data' => Periodo::query()->orderByDesc('anio')->orderByDesc('semestre')->get(['id', 'anio', 'semestre'])]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->requireCoordinator($request);
        $data = $this->validateCentro($request);

        $centro = DB::transaction(function () use ($data) {
            $this->assertUniqueInternalCenter($data['es_interno']);
            $centro = CentroPractica::create($this->centerAttributes($data));
            $this->syncRelations($centro, $data);

            return $centro;
        });

        return response()->json(['data' => $this->serializeCentro($this->catalogQuery()->findOrFail($centro->id), true)], 201);
    }

    public function update(Request $request, CentroPractica $centroPractica): JsonResponse
    {
        $this->requireCoordinator($request);
        $data = $this->validateCentro($request, $centroPractica);

        if ($centroPractica->fecha_alta !== null && (bool) $data['es_interno'] !== (bool) $centroPractica->es_interno) {
            throw ValidationException::withMessages([
                'es_interno' => 'El tipo de centro solo puede cambiarse mientras está propuesto.',
            ]);
        }

        DB::transaction(function () use ($centroPractica, $data) {
            $this->assertUniqueInternalCenter($data['es_interno'], $centroPractica->id);
            $centroPractica->update($this->centerAttributes($data, $centroPractica));
            $this->syncRelations($centroPractica, $data);
        });

        return response()->json(['data' => $this->serializeCentro($this->catalogQuery()->findOrFail($centroPractica->id), true)]);
    }

    public function darDeBaja(Request $request, CentroPractica $centroPractica): JsonResponse
    {
        $this->requireCoordinator($request);
        $data = $request->validate([
            'motivo_baja' => ['required', 'string', 'max:1000'],
            'fecha_baja' => ['nullable', 'date'],
        ]);

        if ($this->hasCommittedPractices($centroPractica)) {
            throw ValidationException::withMessages([
                'centro' => 'No se puede dar de baja mientras tenga una práctica asignada, aprobada o en curso.',
            ]);
        }

        $centroPractica->update([
            'fecha_baja' => $data['fecha_baja'] ?? now()->toDateString(),
            'motivo_baja' => trim($data['motivo_baja']),
        ]);

        return response()->json(['data' => $this->serializeCentro($this->catalogQuery()->findOrFail($centroPractica->id), true)]);
    }

    public function reactivar(Request $request, CentroPractica $centroPractica): JsonResponse
    {
        $this->requireCoordinator($request);

        $centroPractica->update(['fecha_baja' => null, 'motivo_baja' => null]);

        return response()->json(['data' => $this->serializeCentro($this->catalogQuery()->findOrFail($centroPractica->id), true)]);
    }

    public function storeSupervisor(Request $request, CentroPractica $centroPractica): JsonResponse
    {
        $this->requireCoordinator($request);
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'correo' => ['required', 'email', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'cargo' => ['nullable', 'string', 'max:255'],
            'unidad' => ['nullable', 'string', 'max:255'],
        ]);

        abort_if($centroPractica->fecha_baja && $centroPractica->fecha_baja->lessThanOrEqualTo(today()), 422, 'No se pueden agregar supervisores a un centro dado de baja.');
        if ($centroPractica->supervisores()->where('correo', trim($data['correo']))->exists()) {
            throw ValidationException::withMessages(['correo' => 'Ya existe un supervisor con ese correo en este centro.']);
        }

        $centroPractica->supervisores()->create([
            'nombre' => trim($data['nombre']),
            'correo' => trim($data['correo']),
            'telefono' => isset($data['telefono']) ? trim($data['telefono']) : null,
            'cargo' => isset($data['cargo']) ? trim($data['cargo']) : null,
            'unidad' => isset($data['unidad']) ? trim($data['unidad']) : null,
            'fecha_alta' => null,
            'fecha_baja' => null,
        ]);

        return response()->json(['data' => $this->serializeCentro($this->catalogQuery()->findOrFail($centroPractica->id), true)], 201);
    }

    public function activarSupervisor(Request $request, CentroPractica $centroPractica, Supervisor $supervisor, CuentaSupervisorService $cuentas): JsonResponse
    {
        $this->requireCoordinator($request);
        abort_unless((int) $supervisor->centro_id === (int) $centroPractica->id, 404);

        if (!$this->centroPuedeRecibirEstudiantes($centroPractica)) {
            throw ValidationException::withMessages(['centro' => 'El centro debe estar activo y, si es externo, tener un acuerdo vigente con PDF para activar supervisores.']);
        }
        if ($supervisor->fecha_baja && $supervisor->fecha_baja->lessThanOrEqualTo(today())) {
            throw ValidationException::withMessages(['supervisor' => 'Un supervisor dado de baja no se puede reactivar desde esta acción.']);
        }

        // HU-19: al activarlo se crea o vincula su cuenta; si el correo es de una cuenta interna no se activa nada
        $invitar = DB::transaction(function () use ($supervisor, $cuentas) {
            $supervisor->update(['fecha_alta' => today()->toDateString(), 'fecha_baja' => null]);

            return $cuentas->asegurar($supervisor);
        });
        $mensaje = 'Supervisor(a) activado.';
        if ($invitar) {
            $mensaje = $cuentas->invitar($invitar)
                ? 'Supervisor(a) activado. Le enviamos un correo para crear su contraseña.'
                : 'Supervisor(a) activado. No se pudo enviar el correo: puede crear su contraseña con "¿Olvidaste tu contraseña?".';
        }

        return response()->json(['data' => $this->serializeCentro($this->catalogQuery()->findOrFail($centroPractica->id), true), 'message' => $mensaje]);
    }

    // Diálogo "Agregar supervisor(a)": dice si el correo ya tiene una cuenta de supervisor(a), p. ej. creada en Usuarios (HU-05)
    public function cuentaSupervisor(Request $request, CentroPractica $centroPractica): JsonResponse
    {
        $this->requireCoordinator($request);
        $correo = Str::lower(trim((string) $request->query('correo')));
        $cuenta = $correo === '' ? null : User::where('email', $correo)->first();

        return response()->json(['data' => [
            'cuenta' => $cuenta?->esSupervisor() ? ['nombre' => $cuenta->name, 'activa' => $cuenta->fecha_baja === null] : null,
            'interna' => $cuenta !== null && ! $cuenta->esSupervisor(),
            'en_este_centro' => $correo !== '' && $centroPractica->supervisores()->where('correo', $correo)->exists(),
        ]]);
    }

    // Buscador del diálogo: cuentas de supervisor(a) por nombre o correo (como la búsqueda de la nómina, HU-07)
    public function buscarCuentasSupervisor(Request $request, CentroPractica $centroPractica): JsonResponse
    {
        $this->requireCoordinator($request);
        $texto = trim((string) $request->query('q'));
        if (mb_strlen($texto) < 2) {
            return response()->json(['data' => []]);
        }

        $patron = '%'.addcslashes($texto, '\\%_').'%';
        $enEsteCentro = $centroPractica->supervisores()->pluck('correo')->map(fn ($correo) => Str::lower($correo));
        $cuentas = User::where('rol', 'supervisor')
            ->where(fn ($q) => $q->where('name', 'like', $patron)->orWhere('email', 'like', $patron))
            ->orderBy('name')
            ->limit(10)
            ->get();

        return response()->json(['data' => $cuentas->map(fn (User $cuenta) => [
            'nombre' => $cuenta->name,
            'correo' => $cuenta->email,
            'activa' => $cuenta->fecha_baja === null,
            'en_este_centro' => $enEsteCentro->contains(Str::lower($cuenta->email)),
        ])->values()]);
    }

    // Agrega un supervisor(a) al centro como "Agregar un estudiante" en la nómina: si su cuenta ya existe se le asigna,
    // si no, se crea. Si el centro ya puede recibir estudiantes queda activo con su cuenta (HU-19);
    // si no, queda propuesto y se aprueba cuando el centro tenga acuerdo vigente.
    public function asignarSupervisor(Request $request, CentroPractica $centroPractica, CuentaSupervisorService $cuentas): JsonResponse
    {
        $this->requireCoordinator($request);
        $data = $request->validate([
            'correo' => ['required', 'email', 'max:255'],
            'nombre' => ['nullable', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'cargo' => ['nullable', 'string', 'max:255'],
            'unidad' => ['nullable', 'string', 'max:255'],
        ]);

        abort_if($centroPractica->fecha_baja && $centroPractica->fecha_baja->lessThanOrEqualTo(today()), 422, 'No se pueden agregar supervisores a un centro dado de baja.');
        $correo = Str::lower(trim($data['correo']));
        $cuenta = User::where('email', $correo)->first();
        if ($cuenta && ! $cuenta->esSupervisor()) {
            throw ValidationException::withMessages(['correo' => 'El correo pertenece a una cuenta interna de la universidad. Usa su correo del centro.']);
        }
        if ($centroPractica->supervisores()->where('correo', $correo)->exists()) {
            throw ValidationException::withMessages(['correo' => 'Ya existe un supervisor con ese correo en este centro.']);
        }
        // Con cuenta existente se usa su nombre, para que el centro y la cuenta digan lo mismo
        $nombre = $cuenta?->name ?? trim((string) ($data['nombre'] ?? ''));
        if ($nombre === '') {
            throw ValidationException::withMessages(['nombre' => 'Ingresa el nombre completo.']);
        }

        $activar = $this->centroPuedeRecibirEstudiantes($centroPractica);
        $invitar = DB::transaction(function () use ($centroPractica, $data, $correo, $nombre, $activar, $cuentas) {
            $supervisor = $centroPractica->supervisores()->create([
                'nombre' => $nombre,
                'correo' => $correo,
                'telefono' => isset($data['telefono']) ? trim($data['telefono']) : null,
                'cargo' => isset($data['cargo']) ? trim($data['cargo']) : null,
                'unidad' => isset($data['unidad']) ? trim($data['unidad']) : null,
                'fecha_alta' => $activar ? today()->toDateString() : null,
                'fecha_baja' => null,
            ]);

            return $activar ? $cuentas->asegurar($supervisor) : null;
        });

        $mensaje = match (true) {
            ! $activar => 'Supervisor(a) agregado como propuesto: podrás aprobarlo cuando el centro tenga un acuerdo vigente.',
            $invitar === null => 'Supervisor(a) asignado al centro con su cuenta existente.',
            $cuentas->invitar($invitar) => 'Supervisor(a) activado. Le enviamos un correo para crear su contraseña.',
            default => 'Supervisor(a) activado. No se pudo enviar el correo: puede crear su contraseña con "¿Olvidaste tu contraseña?".',
        };

        return response()->json(['data' => $this->serializeCentro($this->catalogQuery()->findOrFail($centroPractica->id), true), 'message' => $mensaje], 201);
    }

    public function darDeBajaSupervisor(Request $request, CentroPractica $centroPractica, Supervisor $supervisor, CuentaSupervisorService $cuentas): JsonResponse
    {
        $this->requireCoordinator($request);
        abort_unless((int) $supervisor->centro_id === (int) $centroPractica->id, 404);
        abort_if($supervisor->fecha_baja && $supervisor->fecha_baja->lessThanOrEqualTo(today()), 422, 'El supervisor ya está dado de baja.');

        // Conserva las prácticas existentes; la elegibilidad futura exige que el supervisor esté activo.
        DB::transaction(function () use ($supervisor, $cuentas) {
            $supervisor->update(['fecha_baja' => today()->toDateString()]);
            $cuentas->alDarDeBaja($supervisor); // HU-19: su cuenta se cierra si ya no supervisa nada
        });

        return response()->json(['data' => $this->serializeCentro($this->catalogQuery()->findOrFail($centroPractica->id), true)]);
    }

    private function centroPuedeRecibirEstudiantes(CentroPractica $centro): bool
    {
        if (!$centro->fecha_alta || $centro->fecha_alta->isFuture()
            || ($centro->fecha_baja && $centro->fecha_baja->lessThanOrEqualTo(today()))) {
            return false;
        }
        if ($centro->es_interno) {
            return true;
        }

        return $centro->acuerdos()->whereNotNull('fecha_inicio')->whereDate('fecha_inicio', '<=', today())
            ->where(fn (Builder $query) => $query->whereNull('fecha_termino')->orWhereDate('fecha_termino', '>=', today()))
            ->whereNotNull('archivo_pdf')->exists();
    }

    private function catalogQuery(bool $includeStudentHistory = true): Builder
    {
        $relations = [
            'areas:id,nombre',
            'supervisores',
            'acuerdos' => fn ($query) => $query->orderByDesc('fecha_inicio'),
            'requerimientos.periodo',
            'requerimientos.areas:id,nombre',
        ];
        if ($includeStudentHistory) {
            $relations += [
                'supervisores.practicas.habilitacion.estudiante.user:id,name,email',
                'supervisores.practicas.habilitacion.periodo',
                'supervisores.practicas.historiales',
                'supervisores.practicas.dictamenes',
            ];
        }

        return CentroPractica::query()->with($relations);
    }

    private function restringirACentrosSeleccionables(Builder $query): void
    {
        $query->whereNotNull('fecha_alta')
            ->whereDate('fecha_alta', '<=', today())
            ->where(fn (Builder $builder) => $builder->whereNull('fecha_baja')->orWhereDate('fecha_baja', '>', today()))
            ->where(function (Builder $builder) {
                $builder->where('es_interno', true)->orWhereHas('acuerdos', fn (Builder $acuerdos) => $acuerdos
                    ->whereNotNull('fecha_inicio')
                    ->whereDate('fecha_inicio', '<=', today())
                    ->whereNotNull('archivo_pdf')
                    ->where(fn (Builder $vigencia) => $vigencia->whereNull('fecha_termino')->orWhereDate('fecha_termino', '>=', today())));
            });
    }

    private function serializeCentro(CentroPractica $centro, bool $includeStudentHistory = false, bool $includePerception = false): array
    {
        $data = $centro->toArray();
        $data['estado'] = $this->estadoCentro($centro);
        $data['acuerdos'] = $centro->acuerdos->map(function ($acuerdo) use ($centro, $includeStudentHistory) {
            $agreementStatus = $centro->es_interno ? 'exento' : match (true) {
                !$acuerdo->archivo_pdf || $acuerdo->fecha_inicio === null => 'en_tramite',
                $acuerdo->fecha_inicio->isFuture() => 'en_tramite',
                $acuerdo->fecha_termino !== null && $acuerdo->fecha_termino->lessThan(today()) => 'vencido',
                default => 'vigente',
            };

            $fields = $includeStudentHistory
                ? $acuerdo->toArray()
                : $acuerdo->only(['id', 'tipo', 'fecha_inicio', 'fecha_termino']);

            return [...$fields, 'estado' => $agreementStatus];
        })
            // El que rige hoy va primero aunque ya haya una renovación con fecha de inicio posterior
            ->sortBy(fn (array $acuerdo) => $acuerdo['estado'] === 'vigente' ? 0 : 1)
            ->values()->all();
        $data['estado_acuerdo'] = $centro->es_interno
            ? 'exento'
            : ($data['acuerdos'][0]['estado'] ?? 'sin_acuerdo');
        // La ficha muestra solo promedios de encuestas enviadas, nunca identidades ni respuestas individuales.
        if ($includePerception) {
            $data['percepcion_centro'] = $this->resumenPercepcionCentro($centro);
        }
        $data['requerimientos'] = $centro->requerimientos->map(function ($requerimiento) use ($centro) {
            $ocupados = DB::table('practicas')
                ->join('supervisores', 'supervisores.id', '=', 'practicas.supervisor_id')
                ->join('habilitaciones', 'habilitaciones.id', '=', 'practicas.habilitacion_id')
                ->join('tipos_practica', 'tipos_practica.id', '=', 'habilitaciones.tipo_practica_id')
                ->where('supervisores.centro_id', $centro->id)
                ->where('habilitaciones.periodo_id', $requerimiento->periodo_id)
                ->where('tipos_practica.categoria', $requerimiento->categoria)
                ->whereRaw('(select hp.estado_nuevo from historiales_practica hp where hp.practica_id = practicas.id order by hp.fecha_hora desc, hp.id desc limit 1) in (?, ?, ?)', self::ESTADOS_QUE_OCUPAN_CUPO)
                ->count();

            return [...$requerimiento->toArray(), 'ocupados' => $ocupados, 'disponibles' => max(0, $requerimiento->cupos - $ocupados)];
        })->values()->all();
        $data['estudiantes'] = $includeStudentHistory ? $centro->supervisores->flatMap(function ($supervisor) {
            return $supervisor->practicas->map(function ($practica) use ($supervisor) {
                $habilitacion = $practica->habilitacion;
                $estudiante = $habilitacion?->estudiante;
                $periodo = $habilitacion?->periodo;
                $estado = $practica->historiales->first()?->estado_nuevo;
                $dictamen = $practica->dictamenes->sortByDesc('fecha')->first();

                return [
                    'practica_id' => $practica->id,
                    'nombre' => $estudiante?->user?->name,
                    'correo' => $estudiante?->user?->email,
                    'periodo' => $periodo ? "{$periodo->semestre}º sem {$periodo->anio}" : null,
                    'tipo_practica_id' => $habilitacion?->tipo_practica_id,
                    'supervisor' => $supervisor->nombre,
                    'fecha_inicio' => $practica->fecha_inicio?->toDateString(),
                    'fecha_fin' => $practica->fecha_fin?->toDateString(),
                    'estado' => $estado,
                    'resultado' => $dictamen?->resultado,
                ];
            })->filter(fn (?array $estudiante) => in_array($estudiante['estado'] ?? null, self::ESTADOS_VISIBLES_EN_HISTORIAL, true));
        })->values()->all() : [];

        return $data;
    }

    private function resumenPercepcionCentro(CentroPractica $centro): array
    {
        $claves = [
            'satisfaccion_practica' => 'Satisfacción general de la práctica',
            'satisfaccion_productos' => 'Satisfacción con los productos',
            'satisfaccion_trato' => 'Trato recibido',
            'ambiente_laboral' => 'Ambiente laboral',
            'comunicacion_equipo' => 'Comunicación con el equipo',
            'valoracion_aportes' => 'Valoración de los aportes',
            'aprendizajes' => 'Aprendizajes logrados',
        ];

        $respuestas = DB::table('respuestas_instrumento as r')
            ->join('plantillas_instrumento as pi', 'pi.id', '=', 'r.plantilla_id')
            ->join('practicas as p', 'p.id', '=', 'r.practica_id')
            ->join('supervisores as s', 's.id', '=', 'p.supervisor_id')
            ->where('s.centro_id', $centro->id)
            ->whereNotNull('r.fecha_envio')
            ->where('pi.instrumento', 'encuesta')->whereNull('pi.tipo_practica_id')
            ->whereRaw("(select hp.estado_nuevo from historiales_practica hp where hp.practica_id = p.id order by hp.fecha_hora desc, hp.id desc limit 1) in ('confirmada','en_curso','finalizada')")
            ->whereRaw("r.id = (select r2.id from respuestas_instrumento r2 join plantillas_instrumento pi2 on pi2.id = r2.plantilla_id where r2.practica_id = r.practica_id and r2.fecha_envio is not null and pi2.instrumento = 'encuesta' and pi2.tipo_practica_id is null order by r2.fecha_envio desc, r2.id desc limit 1)")
            ->select('r.id', 'r.practica_id')->get();

        $valores = $respuestas->isEmpty() ? collect() : DB::table('detalles_respuesta as d')
            ->join('items as i', 'i.id', '=', 'd.item_id')
            ->join('opciones as o', 'o.id', '=', 'd.opcion_id')
            ->whereIn('d.respuesta_id', $respuestas->pluck('id'))->whereIn('i.clave', array_keys($claves))
            ->whereBetween('o.valor_numerico', [1, 5])
            ->select('d.respuesta_id', 'i.clave', 'o.valor_numerico')->get();

        $preguntas = collect($claves)->map(function (string $nombre, string $clave) use ($valores) {
            $items = $valores->where('clave', $clave)->pluck('valor_numerico');
            return ['clave' => $clave, 'nombre' => $nombre, 'promedio' => $items->isEmpty() ? null : round($items->avg(), 2), 'respuestas' => $items->count()];
        })->values()->all();
        $promediosPorRespuesta = $valores->groupBy('respuesta_id')
            ->map(fn (Collection $items) => $items->avg('valor_numerico'));
        $promedioCentro = $promediosPorRespuesta->isEmpty() ? null : round($promediosPorRespuesta->avg(), 2);

        return [
            'promedio_estrellas' => $promedioCentro,
            'respuestas' => $promediosPorRespuesta->count(),
            'preguntas' => $preguntas,
            'formula' => 'Para cada estudiante se promedian sus estrellas respondidas (escala de 1 a 5); el puntaje del centro es el promedio de esos promedios individuales.',
        ];
    }

    private function resumenPercepcionCentros(array $centroIds): array
    {
        if ($centroIds === []) return [];
        $respuestas = DB::table('respuestas_instrumento as r')
            ->join('plantillas_instrumento as pi', 'pi.id', '=', 'r.plantilla_id')
            ->join('practicas as p', 'p.id', '=', 'r.practica_id')
            ->join('supervisores as s', 's.id', '=', 'p.supervisor_id')
            ->whereIn('s.centro_id', $centroIds)->whereNotNull('r.fecha_envio')
            ->where('pi.instrumento', 'encuesta')->whereNull('pi.tipo_practica_id')
            ->whereRaw("(select hp.estado_nuevo from historiales_practica hp where hp.practica_id = p.id order by hp.fecha_hora desc, hp.id desc limit 1) in ('confirmada','en_curso','finalizada')")
            ->whereRaw("r.id = (select r2.id from respuestas_instrumento r2 join plantillas_instrumento pi2 on pi2.id = r2.plantilla_id where r2.practica_id = r.practica_id and r2.fecha_envio is not null and pi2.instrumento = 'encuesta' and pi2.tipo_practica_id is null order by r2.fecha_envio desc, r2.id desc limit 1)")
            ->select('r.id', 's.centro_id')->get();
        if ($respuestas->isEmpty()) return [];
        $porRespuesta = $respuestas->keyBy('id');
        $valores = DB::table('detalles_respuesta as d')->join('items as i', 'i.id', '=', 'd.item_id')
            ->join('opciones as o', 'o.id', '=', 'd.opcion_id')->whereIn('d.respuesta_id', $respuestas->pluck('id'))
            ->whereIn('i.clave', ['satisfaccion_practica', 'satisfaccion_productos', 'satisfaccion_trato', 'ambiente_laboral', 'comunicacion_equipo', 'valoracion_aportes', 'aprendizajes'])
            ->whereBetween('o.valor_numerico', [1, 5])->select('d.respuesta_id', 'o.valor_numerico')->get();
        return $valores->groupBy('respuesta_id')->map(fn ($items) => [
            'centro_id' => $porRespuesta[$items->first()->respuesta_id]->centro_id,
            'promedio' => $items->avg('valor_numerico'),
        ])->groupBy('centro_id')->map(fn ($items) => [
            'promedio_estrellas' => round($items->avg('promedio'), 2), 'respuestas' => $items->count(),
        ])->all();
    }

    private function estadoCentro(CentroPractica $centro): string
    {
        if ($centro->fecha_baja !== null && $centro->fecha_baja->lessThanOrEqualTo(today())) {
            return 'dado_de_baja';
        }
        if ($centro->fecha_alta === null || $centro->fecha_alta->isFuture()) {
            return 'propuesto';
        }

        if (!$centro->puedeRecibirEstudiantes()) {
            return 'sin_acuerdo';
        }

        return $centro->fecha_baja !== null ? 'baja_programada' : 'activo';
    }

    private function acuerdoVigenteQuery(Builder $query): Builder
    {
        return $query->whereNotNull('fecha_inicio')->whereDate('fecha_inicio', '<=', today())
            ->whereNotNull('archivo_pdf')
            ->where(fn (Builder $vigencia) => $vigencia->whereNull('fecha_termino')->orWhereDate('fecha_termino', '>=', today()));
    }

    private function validateCentro(Request $request, ?CentroPractica $centro = null): array
    {
        if ($request->filled('rut')) {
            $request->merge(['rut' => $this->formatRut((string) $request->input('rut'))]);
        }

        $data = $request->validate([
            'rut' => [
                'required', 'string', 'max:12',
                Rule::unique('centros_practica', 'rut')->ignore($centro?->id),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value !== null && Rut::normalizar((string) $value) === null) {
                        $fail('Ingresa un RUT chileno válido.');
                    }
                },
            ],
            'razon_social' => ['required', 'string', 'max:255'],
            'nombre' => ['required', 'string', 'max:255'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'es_interno' => ['required', 'boolean'],
            // La activación corresponde al flujo de formalización del acuerdo (HU-10).
            'fecha_alta' => ['prohibited'],
            'area_ids' => [$centro ? 'sometimes' : 'required', 'array', 'min:1'],
            'area_ids.*' => ['integer', 'distinct', 'exists:areas,id'],
            'requerimientos' => ['sometimes', 'array'],
            'requerimientos.*.periodo_id' => ['required', 'integer', 'exists:periodos,id'],
            'requerimientos.*.categoria' => ['required', Rule::in(['laboral', 'profesional'])],
            'requerimientos.*.cupos' => ['required', 'integer', 'min:0', 'max:65535'],
            'requerimientos.*.area_ids' => ['sometimes', 'array'],
            // Las mismas áreas pueden repetirse en distintos requerimientos; la unicidad
            // se verifica por separado dentro de cada fila para no rechazar esas repeticiones.
            'requerimientos.*.area_ids.*' => ['integer', 'exists:areas,id'],
            'supervisores' => [$centro ? 'prohibited' : 'required', 'array', 'min:1'],
            'supervisores.*.nombre' => ['required', 'string', 'max:255'],
            'supervisores.*.correo' => ['required', 'email', 'max:255'],
            'supervisores.*.telefono' => ['nullable', 'string', 'max:30'],
            'supervisores.*.cargo' => ['nullable', 'string', 'max:255'],
            'supervisores.*.unidad' => ['nullable', 'string', 'max:255'],
        ]);

        foreach ($data['requerimientos'] ?? [] as $index => $row) {
            $areaIds = array_map('intval', $row['area_ids'] ?? []);
            if (count($areaIds) !== count(array_unique($areaIds))) {
                throw ValidationException::withMessages([
                    "requerimientos.{$index}.area_ids" => 'No repitas un área dentro del mismo requerimiento.',
                ]);
            }

            foreach (array_slice($data['requerimientos'] ?? [], $index + 1) as $other) {
                if ((int) $row['periodo_id'] === (int) $other['periodo_id'] && $row['categoria'] === $other['categoria']) {
                    throw ValidationException::withMessages([
                        'requerimientos' => 'No repitas la categoría para el mismo período; los cupos laborales se comparten entre Laboral I y II.',
                    ]);
                }
            }
        }

        $supervisorEmails = array_map(
            fn (array $supervisor) => mb_strtolower(trim($supervisor['correo'])),
            $data['supervisores'] ?? [],
        );
        if (count($supervisorEmails) !== count(array_unique($supervisorEmails))) {
            throw ValidationException::withMessages([
                'supervisores' => 'No repitas el correo de un supervisor dentro del mismo centro.',
            ]);
        }

        if (isset($data['rut'])) {
            $data['rut'] = $this->formatRut((string) $data['rut']);
        }

        return $data;
    }

    private function centerAttributes(array $data, ?CentroPractica $centro = null): array
    {
        return [
            'rut' => $data['rut'] ?? null,
            'razon_social' => trim($data['razon_social']),
            'nombre' => trim($data['nombre']),
            'direccion' => isset($data['direccion']) ? trim($data['direccion']) : null,
            'telefono' => isset($data['telefono']) ? trim($data['telefono']) : null,
            'es_interno' => $data['es_interno'],
            // Centros externos quedan propuestos hasta la formalización del acuerdo
            // (HU-10). El centro interno está exento y puede quedar activo al registrarse.
            'fecha_alta' => $data['es_interno']
                ? ($centro?->fecha_alta ?? today()->toDateString())
                : $centro?->fecha_alta,
        ];
    }

    private function syncRelations(CentroPractica $centro, array $data): void
    {
        foreach ($data['supervisores'] ?? [] as $supervisor) {
            $centro->supervisores()->create([
                'nombre' => trim($supervisor['nombre']),
                'correo' => trim($supervisor['correo']),
                'telefono' => isset($supervisor['telefono']) ? trim($supervisor['telefono']) : null,
                'cargo' => isset($supervisor['cargo']) ? trim($supervisor['cargo']) : null,
                'unidad' => isset($supervisor['unidad']) ? trim($supervisor['unidad']) : null,
                'fecha_alta' => null,
                'fecha_baja' => null,
            ]);
        }

        if (array_key_exists('area_ids', $data)) {
            $centro->areas()->sync($data['area_ids']);
        }

        if (array_key_exists('requerimientos', $data)) {
            $existentes = $centro->requerimientos()->get()->keyBy(
                fn (RequerimientoCentro $requerimiento) => $requerimiento->periodo_id.'|'.$requerimiento->categoria,
            );
            $conservar = [];

            foreach ($data['requerimientos'] as $row) {
                $clave = $row['periodo_id'].'|'.$row['categoria'];
                $requerimiento = $existentes->get($clave);

                if ($requerimiento) {
                    $requerimiento->update(['cupos' => $row['cupos']]);
                } else {
                    $requerimiento = $centro->requerimientos()->create([
                        'periodo_id' => $row['periodo_id'],
                        'categoria' => $row['categoria'],
                        'cupos' => $row['cupos'],
                    ]);
                }

                $conservar[] = $requerimiento->id;
                if (array_key_exists('area_ids', $row)) {
                    $requerimiento->areas()->sync(array_values(array_unique(array_map('intval', $row['area_ids']))));
                }
            }

            $consulta = $centro->requerimientos();
            if ($conservar === []) {
                $consulta->delete();
            } else {
                $consulta->whereNotIn('id', $conservar)->delete();
            }
        }
    }

    private function assertUniqueInternalCenter(bool $isInternal, ?int $exceptId = null): void
    {
        if (!$isInternal) {
            return;
        }

        $exists = CentroPractica::query()->where('es_interno', true)
            ->when($exceptId, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['es_interno' => 'La UTA se registra como un único centro interno.']);
        }
    }

    private function hasCommittedPractices(CentroPractica $centro): bool
    {
        // El estado vigente se obtiene del último HISTORIAL_PRÁCTICA.
        // La lista corresponde a estados de compromiso definidos para HU-08/HU-09.
        return DB::table('practicas')
            ->join('supervisores', 'supervisores.id', '=', 'practicas.supervisor_id')
            ->where('supervisores.centro_id', $centro->id)
            ->whereRaw('(select hp.estado_nuevo from historiales_practica hp where hp.practica_id = practicas.id order by hp.fecha_hora desc, hp.id desc limit 1) in (?, ?)', self::ESTADOS_QUE_BLOQUEAN_BAJA)
            ->exists();
    }

    private function requireCoordinator(Request $request): void
    {
        abort_unless($request->user()?->gestionaPracticas(), 403, 'Esta acción es exclusiva de la Coordinadora o el Jefe de Carrera.');
    }

    // Con puntos si es válido; si no, tal como venía para que la validación lo informe
    private function formatRut(string $rut): string
    {
        return Rut::normalizar($rut) ?? trim($rut);
    }
}
