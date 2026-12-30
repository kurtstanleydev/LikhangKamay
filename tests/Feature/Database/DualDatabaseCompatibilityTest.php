<?php
namespace Tests\Feature\Database;
use App\Casts\PostgresCompatibleBoolean;
use App\Models\Discount;
use App\Models\OwnerApproval;
use App\Models\Product;
use App\Models\Review;
use App\Models\SellerLocation;
use App\Models\Supply;
use App\Models\User;
use App\Services\Analytics\ShopAnalyticsMetricsService;
use App\Services\Database\DualDatabaseVerificationService;
use App\Services\SponsorshipAnalyticsService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
class DualDatabaseCompatibilityTest extends TestCase {
    protected DualDatabaseVerificationService $verifier;
    protected static ?array $cachedCodebaseAudit = null;
    protected function setUp(): void {
        parent::setUp();
        $this->verifier = app(DualDatabaseVerificationService::class);
    }
    protected function codebaseAudit(): array { return self::$cachedCodebaseAudit ??= $this->verifier->auditCodebaseCompatibility(); }
    protected function makeOfflineVerifier(): DualDatabaseVerificationService {
        return new class extends DualDatabaseVerificationService {
            public function verifyConnection(string $connection): array {
                return [
                    'connection' => $connection,
                    'reachable' => false,
                    'driver' => config("database.connections.{$connection}.driver", $connection),
                    'database' => config("database.connections.{$connection}.database", 'offline_test'),
                    'version' => null,
                    'error' => 'Simulated offline engine for deterministic grammar verification.',
                ];
            }
        };
    }
    public function test_codebase_has_no_banned_data_wiping_commands(): void {
        $audit = $this->codebaseAudit();
        $bannedViolations = array_filter(
            $audit['violations'],
            fn($v) => $v['type'] === 'banned_command'
        );
        $this->assertEmpty(
            $bannedViolations,
            'Banned data-wiping commands found in codebase: ' . json_encode($bannedViolations)
        );
    }
    public function test_all_schema_checks_have_rescue_fallback_guards(): void {
        $audit = $this->codebaseAudit();
        $unguarded = array_filter(
            $audit['violations'],
            fn($v) => $v['type'] === 'unguarded_schema_check'
        );
        $this->assertEmpty(
            $unguarded,
            'Unguarded Schema checks found in app/: ' . json_encode($unguarded)
        );
    }
    public function test_no_boolean_columns_compared_with_integer_literals(): void {
        $audit = $this->codebaseAudit();
        $booleanViolations = array_filter(
            $audit['violations'],
            fn($v) => $v['type'] === 'boolean_anti_pattern'
        );
        $this->assertEmpty(
            $booleanViolations,
            'Boolean columns compared with integer literals: ' . json_encode($booleanViolations)
        );
    }
    public function test_all_migrations_compile_cleanly_on_postgres_grammar(): void {
        $result = $this->verifier->verifyPostgresSchemaCompilation();
        $this->assertTrue($result['passed'], 'Postgres migration compilation errors: ' . json_encode($result['errors']));
        $this->assertGreaterThanOrEqual(172, $result['compiled']);
        $this->assertEmpty($result['errors']);
    }
    public function test_postgres_compatible_boolean_produces_driver_safe_sql(): void {
        $trueVal = PostgresCompatibleBoolean::dbVal(true);
        $falseVal = PostgresCompatibleBoolean::dbVal(false);
        $this->assertInstanceOf(\Illuminate\Contracts\Database\Query\Expression::class, $trueVal);
        $this->assertInstanceOf(\Illuminate\Contracts\Database\Query\Expression::class, $falseVal);
        $pgsqlDiscountSql = Discount::on('pgsql')->where('is_active', $trueVal)->toSql();
        $this->assertStringContainsString('is_active', $pgsqlDiscountSql);
        $this->assertStringContainsString('= true', $pgsqlDiscountSql);
        $pgsqlReviewSql = Review::on('pgsql')->where('is_hidden_from_marketplace', $falseVal)->toSql();
        $this->assertStringContainsString('is_hidden_from_marketplace', $pgsqlReviewSql);
        $this->assertStringContainsString('= false', $pgsqlReviewSql);
        $mysqlDiscountSql = Discount::on('mysql')->where('is_active', $trueVal)->toSql();
        $this->assertStringContainsString('is_active', $mysqlDiscountSql);
        $this->assertStringContainsString('= true', $mysqlDiscountSql);
        $mysqlReviewSql = Review::on('mysql')->where('is_hidden_from_marketplace', $falseVal)->toSql();
        $this->assertStringContainsString('is_hidden_from_marketplace', $mysqlReviewSql);
        $this->assertStringContainsString('= false', $mysqlReviewSql);
    }
    public function test_all_core_eloquent_scopes_compile_valid_sql(): void {
        $scopeCallbacks = [
            'Product::approved' => fn(string $conn) => Product::on($conn)->approved()->toSql(),
            'Product::b2bSupplies' => fn(string $conn) => Product::on($conn)->b2bSupplies()->toSql(),
            'Discount::active' => fn(string $conn) => Discount::on($conn)->active()->toSql(),
            'Review::visibleToMarketplace' => fn(string $conn) => Review::on($conn)->visibleToMarketplace()->toSql(),
            'Supply::lowStock' => fn(string $conn) => Supply::on($conn)->lowStock()->toSql(),
            'Supply::forUser' => fn(string $conn) => Supply::on($conn)->forUser(1)->toSql(),
            'Supply::byCategory' => fn(string $conn) => Supply::on($conn)->byCategory('Raw Materials')->toSql(),
            'SellerLocation::active' => fn(string $conn) => SellerLocation::on($conn)->active()->toSql(),
            'OwnerApproval::pending' => fn(string $conn) => OwnerApproval::on($conn)->pending()->toSql(),
            'OwnerApproval::reviewed' => fn(string $conn) => OwnerApproval::on($conn)->reviewed()->toSql(),
            'OwnerApproval::forDomain' => fn(string $conn) => OwnerApproval::on($conn)->forDomain('hr')->toSql(),
            'Product::search' => fn(string $conn) => Product::on($conn)->search('clay bowl')->toSql(),
        ];
        foreach ($scopeCallbacks as $name => $callback) {
            $pgsqlSql = $callback('pgsql');
            $this->assertNotEmpty($pgsqlSql, "Scope [{$name}] generated empty SQL on pgsql.");
            $this->assertStringNotContainsString('`', $pgsqlSql, "Scope [{$name}] on pgsql contains non-ANSI MySQL backticks.");
        }
        foreach ($scopeCallbacks as $name => $callback) {
            $mysqlSql = $callback('mysql');
            $this->assertNotEmpty($mysqlSql, "Scope [{$name}] generated empty SQL on mysql.");
        }
    }
    public function test_analytics_date_expressions_support_dual_dialects(): void {
        $shopMetrics = app(ShopAnalyticsMetricsService::class);
        $pgMonth = $shopMetrics->monthNumberExpression('orders.created_at', 'pgsql');
        $pgYear = $shopMetrics->yearNumberExpression('orders.created_at', 'pgsql');
        $pgDayOfWeek = $shopMetrics->dayOfWeekExpression('orders.created_at', 'pgsql');
        $pgHour = $shopMetrics->hourExpression('orders.created_at', 'pgsql');
        $pgYearMonth = $shopMetrics->yearMonthExpression('orders.created_at', 'pgsql');
        $pgDiff = $shopMetrics->dateDiffExpression('orders.created_at', 'orders.updated_at', 'pgsql');
        $this->assertStringContainsString('EXTRACT(MONTH FROM', $pgMonth);
        $this->assertStringContainsString('EXTRACT(YEAR FROM', $pgYear);
        $this->assertStringContainsString('to_char', $pgDayOfWeek);
        $this->assertStringContainsString('EXTRACT(HOUR FROM', $pgHour);
        $this->assertStringContainsString('to_char', $pgYearMonth);
        $this->assertStringContainsString('::date', $pgDiff);
        $myMonth = $shopMetrics->monthNumberExpression('orders.created_at', 'mysql');
        $myYear = $shopMetrics->yearNumberExpression('orders.created_at', 'mysql');
        $myDayOfWeek = $shopMetrics->dayOfWeekExpression('orders.created_at', 'mysql');
        $myHour = $shopMetrics->hourExpression('orders.created_at', 'mysql');
        $myYearMonth = $shopMetrics->yearMonthExpression('orders.created_at', 'mysql');
        $myDiff = $shopMetrics->dateDiffExpression('orders.created_at', 'orders.updated_at', 'mysql');
        $this->assertStringContainsString('MONTH(', $myMonth);
        $this->assertStringContainsString('YEAR(', $myYear);
        $this->assertStringContainsString('DAYOFWEEK(', $myDayOfWeek);
        $this->assertStringContainsString('HOUR(', $myHour);
        $this->assertStringContainsString('DATE_FORMAT(', $myYearMonth);
        $this->assertStringContainsString('DATEDIFF(', $myDiff);
        $sqliteMonth = $shopMetrics->monthNumberExpression('orders.created_at', 'sqlite');
        $sqliteDiff = $shopMetrics->dateDiffExpression('orders.created_at', 'orders.updated_at', 'sqlite');
        $this->assertStringContainsString("strftime('%m'", $sqliteMonth);
        $this->assertStringContainsString('julianday(', $sqliteDiff);
    }
    public function test_json_queries_compile_safely(): void {
        $pgJsonLengthSql = Product::on('pgsql')->whereJsonLength('gallery_paths', '<', 3)->toSql();
        $this->assertNotEmpty($pgJsonLengthSql);
        $pgGalleryCountSql = Product::on('pgsql')->whereGalleryCount('<', 3)->toSql();
        $this->assertNotEmpty($pgGalleryCountSql);
        $this->assertStringContainsString('jsonb_typeof', $pgGalleryCountSql);
        $this->assertStringContainsString('jsonb_array_length', $pgGalleryCountSql);
        $pgJsonContainsSql = User::on('pgsql')->whereJsonContains('modules_enabled', 'pos')->toSql();
        $this->assertNotEmpty($pgJsonContainsSql);
        $pgArrowSql = User::on('pgsql')->where('modules_enabled->pos', 'true')->toSql();
        $this->assertNotEmpty($pgArrowSql);
        $this->assertStringContainsString('->>', $pgArrowSql);
        $myJsonLengthSql = Product::on('mysql')->whereJsonLength('gallery_paths', '<', 3)->toSql();
        $this->assertNotEmpty($myJsonLengthSql);
        $myGalleryCountSql = Product::on('mysql')->whereGalleryCount('<', 3)->toSql();
        $this->assertNotEmpty($myGalleryCountSql);
        $this->assertStringContainsString('JSON_TYPE', $myGalleryCountSql);
        $this->assertStringContainsString('JSON_LENGTH', $myGalleryCountSql);
        $myJsonContainsSql = User::on('mysql')->whereJsonContains('modules_enabled', 'pos')->toSql();
        $this->assertNotEmpty($myJsonContainsSql);
        $myArrowSql = User::on('mysql')->where('modules_enabled->pos', 'true')->toSql();
        $this->assertNotEmpty($myArrowSql);
        $this->assertStringContainsString('json_extract', $myArrowSql);
    }
    public function test_schema_fallback_guards_gracefully_handle_missing_columns(): void {
        $hasColumn = rescue(fn() => Schema::hasColumn('non_existent_table_xyz', 'non_existent_column'), false);
        $this->assertFalse($hasColumn);
        $hasTable = rescue(fn() => Schema::hasTable('non_existent_table_xyz'), false);
        $this->assertFalse($hasTable);
    }
    public function test_db_verify_dual_command_executes_successfully(): void {
        config(['database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $sqliteStatus = $this->verifier->verifyConnection('sqlite');
        $this->assertTrue($sqliteStatus['reachable']);
        $this->app->instance(DualDatabaseVerificationService::class, $this->makeOfflineVerifier());
        $buffer = new \Symfony\Component\Console\Output\BufferedOutput();
        $exitCode = Artisan::call('db:verify-dual', [], $buffer);
        $output = $buffer->fetch();
        $this->assertEquals(0, $exitCode, "db:verify-dual failed with output:\n" . $output);
        $this->assertStringContainsString('ZERO banned commands', $output);
        $this->assertStringContainsString('guarded with rescue()', $output);
        $this->assertStringContainsString('Dual-Database Compatibility Verifications Succeeded', $output);
    }
    public function test_nesting_detection_accurately_identifies_guarded_and_unguarded_schema_calls(): void {
        $guarded = 'function test() { return rescue(fn() => Schema::hasColumn("users", "role"), false); }';
        $posGuarded = strpos($guarded, 'hasColumn');
        $this->assertTrue($this->verifier->isGuardedByRescueOrTry($guarded, $posGuarded));
        $guardedTry = 'function test() { try { return Schema::hasColumn("users", "role"); } catch (\Throwable) { return false; } }';
        $posTry = strpos($guardedTry, 'hasColumn');
        $this->assertTrue($this->verifier->isGuardedByRescueOrTry($guardedTry, $posTry));
        $siblingUnguarded = 'function a() { rescue(fn() => 1); } function b() { return Schema::hasColumn("users", "role"); }';
        $posUnguarded = strpos($siblingUnguarded, 'Schema::hasColumn');
        $this->assertFalse($this->verifier->isGuardedByRescueOrTry($siblingUnguarded, $posUnguarded));
    }
    public function test_database_credentials_isolate_symmetrically(): void {
        $mysqlPort = config('database.connections.mysql.port');
        $pgsqlPort = config('database.connections.pgsql.port');
        $this->assertEquals('3306', (string) $mysqlPort);
        $this->assertEquals('5432', (string) $pgsqlPort);
    }
    public function test_offline_date_expressions_compile_cleanly(): void {
        $result = $this->makeOfflineVerifier()->verifyDateExpressions('pgsql');
        $this->assertTrue($result['passed']);
        foreach ($result['checks'] as $checkName => $check) {
            $this->assertEquals('passed', $check['status']);
            $this->assertNotEmpty($check['expr']);
        }
    }
}
