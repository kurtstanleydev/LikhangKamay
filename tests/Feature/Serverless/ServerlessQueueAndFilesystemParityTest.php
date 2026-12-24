<?php
namespace Tests\Feature\Serverless;
use App\Services\StorageUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class ServerlessQueueAndFilesystemParityTest extends TestCase {
    use RefreshDatabase;
    public function test_vercel_json_contains_required_cron_and_environment_parity(): void {
        $vercelJsonPath = base_path('vercel.json');
        $this->assertFileExists($vercelJsonPath);
        $vercelConfig = json_decode(file_get_contents($vercelJsonPath), true);
        $this->assertIsArray($vercelConfig);
        $cronPaths = array_column($vercelConfig['crons'] ?? [], 'path');
        $this->assertContains('/webhooks/cron', $cronPaths);
        $this->assertContains('/webhooks/cron/queue', $cronPaths);
        $env = $vercelConfig['env'] ?? [];
        $this->assertEquals('s3', $env['FILESYSTEM_DISK'] ?? null);
        $this->assertEquals('s3', $env['PUBLIC_DISK_DRIVER'] ?? null);
        $this->assertEquals('/media', $env['MEDIA_PROXY_PATH'] ?? null);
        $this->assertEquals('database', $env['QUEUE_CONNECTION'] ?? null);
        $this->assertEquals('/tmp/storage/app/private', $env['FILESYSTEM_LOCAL_ROOT'] ?? null);
        $mediaRoute = collect($vercelConfig['routes'] ?? [])->firstWhere('src', '/media/(.*)');
        $this->assertIsArray($mediaRoute);
        $this->assertStringContainsString('supabase.co/storage/v1/object/public/likhangkamay-media/$1', $mediaRoute['dest'] ?? '');
        $this->assertSame('*', $mediaRoute['headers']['access-control-allow-origin'] ?? null);
        $this->assertStringContainsString('public', $mediaRoute['headers']['cache-control'] ?? '');
    }
    public function test_storage_url_rewrites_supabase_public_urls_when_media_proxy_is_enabled(): void {
        $directImage = 'https://gejtworzfvhmezqdvqmt.supabase.co/storage/v1/object/public/likhangkamay-media/products/covers/vase.jpg';
        $directGlb = 'https://gejtworzfvhmezqdvqmt.supabase.co/storage/v1/object/public/likhangkamay-media/products/models/vase.glb';
        $googleAvatar = 'https://lh3.googleusercontent.com/a/example-avatar';
        Config::set('app.url', 'https://www.likhangkamay.app');
        Config::set('filesystems.media_proxy_path', '/media');
        Config::set('filesystems.disks.s3.bucket', 'likhangkamay-media');
        $this->assertSame(
            'https://www.likhangkamay.app/media/products/covers/vase.jpg',
            StorageUrl::url($directImage)
        );
        $this->assertSame(
            'https://www.likhangkamay.app/media/products/models/vase.glb',
            StorageUrl::url($directGlb)
        );
        $this->assertSame($googleAvatar, StorageUrl::url($googleAvatar));
        Config::set('filesystems.media_proxy_path', null);
        $this->assertSame($directImage, StorageUrl::url($directImage));
    }
    public function test_filesystems_configuration_supports_serverless_s3_and_tmp_roots(): void {
        $localDisk = config('filesystems.disks.local');
        $s3Disk = config('filesystems.disks.s3');
        $this->assertIsArray($localDisk);
        $this->assertIsArray($s3Disk);
        $this->assertEquals('local', $localDisk['driver']);
        $this->assertEquals('s3', $s3Disk['driver']);
        $this->assertEquals('public', $s3Disk['visibility']);
    }
    public function test_console_schedule_includes_queue_work(): void {
        $consoleRoutes = file_get_contents(base_path('routes/console.php'));
        $this->assertStringContainsString("Schedule::command('queue:work'", $consoleRoutes);
    }
    public function test_ping_endpoint_returns_pong_with_or_without_pending_jobs(): void {
        Artisan::shouldReceive('call')->once()->with('queue:work', ['--stop-when-empty' => true, '--max-time' => 5])->andReturn(0);
        $response = $this->get('/ping');
        $response->assertOk();
        $this->assertEquals('pong', $response->getContent());
        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => json_encode(['displayName' => 'DummyTestJob', 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'data' => ['commandName' => 'DummyTestJob', 'command' => 'O:8:"stdClass":0:{}']]),
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => now()->timestamp,
            'created_at' => now()->timestamp,
        ]);
        $responseWithJobs = $this->get('/ping');
        $responseWithJobs->assertOk();
        $this->assertEquals('pong', $responseWithJobs->getContent());
    }
}
