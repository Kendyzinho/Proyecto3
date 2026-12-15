<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $contenido['titulo'] }}</title>
    @include('pdf._estilos')
    <style>
        table.resultados { width: 100%; border-collapse: collapse; margin: 4pt 0 10pt; font-size: 9.5pt; }
        table.resultados th, table.resultados td { border: 1px solid #000; padding: 3pt 5pt; text-align: left; vertical-align: top; }
        table.resultados tr { page-break-inside: avoid; }
        .resultados .rut { white-space: nowrap; }
        /* Los totales, la firma y la nota de visación van siempre juntos */
        .cierre-acta { page-break-inside: avoid; }
        /* La imagen ocupa el espacio que queda en blanco para firmar a mano */
        .firma.con-imagen { margin-top: 14pt; }
        .con-imagen .imagen { height: 56pt; line-height: 0; vertical-align: bottom; }
        .con-imagen img { max-width: 7cm; max-height: 54pt; }
        /* Marca de agua y nota de un acta anulada */
        .marca-anulada { position: fixed; top: 7.5cm; left: -1cm; width: 18cm; text-align: center; font-size: 80pt; font-weight: bold; color: #f0cccc; transform: rotate(-35deg); z-index: -1; }
        .anulacion { margin: 0 0 14pt; padding: 6pt 8pt; border: 1.5pt solid #b91c1c; color: #b91c1c; text-align: left; }
        .visacion { margin-top: 14pt; font-size: 9pt; text-align: center; }
    </style>
</head>
<body>
    @include('pdf._membrete')

    @if ($contenido['anulacion'])
        <div class="marca-anulada">ANULADA</div>
    @endif

    <p class="fecha">{{ $contenido['lugar_fecha'] }}</p>

    <h1>{{ $contenido['titulo'] }}</h1>

    @if ($contenido['anulacion'])
        <p class="anulacion">{{ $contenido['anulacion'] }}</p>
    @endif

    <p class="sangria">{{ $contenido['parrafo'] }}</p>

    <table class="resultados">
        {{-- El encabezado se repite si la lista ocupa varias páginas --}}
        <thead>
            <tr><th>N°</th><th>RUT</th><th>Estudiante</th><th>Práctica</th><th>Período</th><th>Resultado</th></tr>
        </thead>
        <tbody>
            @foreach ($contenido['filas'] as $fila)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td class="rut">{{ $fila['rut'] }}</td>
                    <td>{{ $fila['estudiante'] }}</td>
                    <td>{{ $fila['tipo_practica'] }}</td>
                    <td>{{ $fila['periodo'] }}</td>
                    <td>{{ ucfirst($fila['resultado']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="cierre-acta">
        <p>{{ $contenido['totales'] }}</p>
        <div @class(['firma', 'con-imagen' => $contenido['imagen_firma']])>
            @if ($contenido['imagen_firma'])
                <p class="imagen"><img src="{{ $contenido['imagen_firma'] }}" alt="Firma"></p>
            @endif
            <p class="linea"></p>
            <p class="nombre">{{ $contenido['firma'][0] }}</p>
            @foreach (array_slice($contenido['firma'], 1) as $linea)
                <p>{{ $linea }}</p>
            @endforeach
        </div>
        <p class="visacion">{{ $contenido['visacion'] }}</p>
    </div>
</body>
</html>
