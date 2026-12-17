<?php

namespace Tests\Feature;

use App\Models\Acta;
use App\Models\Dictamen;
use App\Models\User;
use App\Services\ActaService;
use Database\Seeders\CatalogoSeeder;
use Database\Seeders\Hu23ActasDemoSeeder;
use Database\Seeders\UsuarioSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BaseDeDatosAislada;
use Tests\TestCase;

// HU-23: firma del Jefe de Carrera en las actas
class FirmaTest extends TestCase
{
    use BaseDeDatosAislada;

    private User $jefe;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->seed([CatalogoSeeder::class, UsuarioSeeder::class]);
        $this->jefe = User::where('rol', 'jefe')->firstOrFail();
        $this->actingAs($this->jefe);
    }

    private function subir(UploadedFile $archivo)
    {
        return $this->postJson('/api/actas/firma', ['firma' => $archivo]);
    }

    // Emite un acta con un dictamen de prueba y devuelve su PDF
    private function pdfDeUnActaNueva(): string
    {
        $dictamen = Dictamen::pendientes()->firstOrFail();
        $acta = app(ActaService::class)->visar($this->jefe, [$dictamen->id], 'password');

        return Storage::get(Acta::findOrFail($acta['id'])->archivo_pdf);
    }

    public function test_sube_cambia_y_quita_su_firma(): void
    {
        $this->getJson('/api/actas/firma')->assertOk()->assertJsonPath('data', null);

        $primera = $this->subir(UploadedFile::fake()->image('firma.png', 300, 100))->assertOk()->json('data');
        $this->assertStringStartsWith('data:image/png;base64,', $primera);
        $segunda = $this->subir(UploadedFile::fake()->image('firma.jpg', 400, 100))->assertOk()->json('data');
        $this->assertNotSame($primera, $segunda);
        $this->getJson('/api/actas/firma')->assertOk()->assertJsonPath('data', $segunda);

        $this->deleteJson('/api/actas/firma')->assertOk();
        $this->getJson('/api/actas/firma')->assertOk()->assertJsonPath('data', null);
    }

    public function test_achica_la_imagen_sin_perder_el_fondo_transparente(): void
    {
        $imagen = imagecreatetruecolor(1800, 600);
        imagealphablending($imagen, false);
        imagesavealpha($imagen, true);
        imagefill($imagen, 0, 0, imagecolorallocatealpha($imagen, 0, 0, 0, 127));
        ob_start();
        imagepng($imagen);

        $this->subir(UploadedFile::fake()->createWithContent('firma.png', ob_get_clean()))->assertOk();

        $guardada = imagecreatefromstring(Storage::get("firmas/{$this->jefe->id}.png"));
        $this->assertSame([900, 300], [imagesx($guardada), imagesy($guardada)]);
        $this->assertSame(127, imagecolorsforindex($guardada, imagecolorat($guardada, 10, 10))['alpha']);
    }

    public function test_rechaza_archivos_que_no_sirven(): void
    {
        $this->postJson('/api/actas/firma')->assertUnprocessable()->assertJsonValidationErrors('firma');
        $this->subir(UploadedFile::fake()->create('firma.pdf', 10, 'application/pdf'))
            ->assertUnprocessable()->assertJsonPath('errors.firma.0', 'La firma debe ser una imagen PNG o JPG.');
        $this->subir(UploadedFile::fake()->createWithContent('firma.png', 'esto no es una imagen'))
            ->assertUnprocessable()->assertJsonValidationErrors('firma');
        $this->subir(UploadedFile::fake()->image('firma.png')->size(2049))
            ->assertUnprocessable()->assertJsonPath('errors.firma.0', 'La imagen no puede pesar más de 2 MB.');

        $this->assertSame([], Storage::allFiles('firmas'));
    }

    public function test_la_firma_sale_en_las_actas_nuevas_y_no_cambia_las_emitidas(): void
    {
        $this->seed(Hu23ActasDemoSeeder::class);
        $this->subir(UploadedFile::fake()->image('firma.png', 301, 101))->assertOk();
        $primera = $this->pdfDeUnActaNueva();
        $emitida = Acta::latest('id')->firstOrFail();

        $this->subir(UploadedFile::fake()->image('firma.png', 401, 151))->assertOk();
        $segunda = $this->pdfDeUnActaNueva();

        // Cada acta lleva la firma que había al visarla, reconocida por su tamaño
        $this->assertStringContainsString('/Width 301', $primera);
        $this->assertStringContainsString('/Width 401', $segunda);
        $this->assertStringNotContainsString('/Width 301', $segunda);
        $this->assertSame($primera, Storage::get($emitida->archivo_pdf));
    }

    public function test_sin_firma_no_se_puede_visar(): void
    {
        $this->seed(Hu23ActasDemoSeeder::class);
        $dictamen = Dictamen::pendientes()->firstOrFail();

        $this->postJson('/api/actas', ['dictamenes' => [$dictamen->id], 'password' => 'password'])
            ->assertUnprocessable()->assertJsonValidationErrors('firma');

        $this->subir(UploadedFile::fake()->image('firma.png', 300, 100))->assertOk();
        $this->postJson('/api/actas', ['dictamenes' => [$dictamen->id], 'password' => 'password'])->assertCreated();
    }

    public function test_solo_el_jefe_gestiona_la_firma(): void
    {
        $this->subir(UploadedFile::fake()->image('firma.png'))->assertOk();
        $this->actingAs(User::where('rol', 'coordinadora')->firstOrFail());

        $this->getJson('/api/actas/firma')->assertForbidden();
        $this->subir(UploadedFile::fake()->image('otra.png'))->assertForbidden();
        $this->deleteJson('/api/actas/firma')->assertForbidden();

        // Otro Jefe no ve la firma ajena
        $this->actingAs(User::factory()->create(['rol' => 'jefe']));
        $this->getJson('/api/actas/firma')->assertOk()->assertJsonPath('data', null);
    }
}
