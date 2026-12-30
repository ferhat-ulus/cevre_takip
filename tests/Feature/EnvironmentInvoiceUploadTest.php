<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class EnvironmentInvoiceUploadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Tests require an in-memory SQLite database.');
        }
        $pdo = DB::connection()->getPdo();
        // A historical data migration uses MySQL JSON functions.
        $pdo->sqliteCreateFunction('JSON_UNQUOTE', fn ($value) => $value, 1);
        $pdo->sqliteCreateFunction('JSON_LENGTH', function ($value) {
            $decoded = json_decode((string) $value, true);
            return is_array($decoded) ? count($decoded) : null;
        }, 1);
        Artisan::call('migrate:fresh', ['--force' => true]);
        DB::table('modules')->where('key', 'accounting')->update(['is_active' => true]);
    }

    public function test_missing_upload_fields_have_clear_messages(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->withSession(['active_module' => 'accounting', 'auth_session_version' => 1])
            ->from('/muhasebe')
            ->post('/api/muhasebe/fatura-listesi', [])
            ->assertRedirect('/muhasebe')
            ->assertSessionHasErrors([
                'period' => 'Fatura dönemi sunucuya ulaşmadı. Dönemi seçip tekrar deneyin.',
                'file' => 'Excel dosyası sunucuya ulaşmadı. Dosyayı yeniden seçip tekrar deneyin.',
            ]);
    }

    public function test_excel_upload_imports_rows_and_requires_confirmation_to_replace(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $path = tempnam(sys_get_temp_dir(), 'invoice');
        $sheet = new Spreadsheet();
        $sheet->getActiveSheet()->fromArray([
            ['Cari Kart Adı', 'TCKN/VKN', 'Açıklama', 'Evrak Tarihi', 'Seri No', 'Sıra No'],
            ['Örnek Firma', '0123456789', 'Hizmet', '18.12.2026', 'ULS', '000001'],
        ]);
        try {
            (new Xlsx($sheet))->save($path);
            $file = fn () => new UploadedFile($path, 'fatura.xlsx', null, null, true);
            $this->actingAs($admin)->withSession(['active_module' => 'accounting', 'auth_session_version' => 1])
                ->from('/muhasebe')->post('/api/muhasebe/fatura-listesi', [
                'period' => '2026-12', 'file' => $file(), 'replace_period' => '0',
            ])->assertRedirect(route('accounting.index', ['section' => 'overview']))->assertSessionHasNoErrors();
            $this->assertDatabaseHas('environment_invoice_records', ['current_account_name' => 'Örnek Firma']);

            $this->actingAs($admin)->withSession(['active_module' => 'accounting', 'auth_session_version' => 1])
                ->post('/api/muhasebe/fatura-listesi', [
                'period' => '2026-12', 'file' => $file(), 'replace_period' => '0',
            ])->assertSessionHasErrors('replace_period');
            $this->actingAs($admin)->withSession(['active_module' => 'accounting', 'auth_session_version' => 1])
                ->post('/api/muhasebe/fatura-listesi', [
                'period' => '2026-12', 'file' => $file(), 'replace_period' => '1',
            ])->assertSessionHasNoErrors();
        } finally {
            $sheet->disconnectWorksheets();
            if (is_file($path)) unlink($path);
        }
    }
}
