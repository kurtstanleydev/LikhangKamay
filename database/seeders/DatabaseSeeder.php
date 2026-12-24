<?php
namespace Database\Seeders;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
class DatabaseSeeder extends Seeder {
    use WithoutModelEvents;
    public function run(): void {
        $this->call(CategorySeeder::class);
        if (!$this->app->environment(['local', 'testing'])) {
            $this->command?->warn('DatabaseSeeder skipped non-production-safe sample accounts outside local/testing.');
            return;
        }
        User::factory()->create(['name' => 'Test User', 'first_name' => 'Test', 'last_name' => 'User', 'email' => 'test@example.com']);
    }
}
