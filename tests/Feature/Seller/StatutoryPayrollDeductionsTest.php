<?php
namespace Tests\Feature\Seller;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\User;
use App\Services\HR\PayrollCalculatorService;
use App\Services\HR\StatutoryDeductionService;
use App\Support\HR\HREmployeeLoader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class StatutoryPayrollDeductionsTest extends TestCase {
    use RefreshDatabase;
    protected StatutoryDeductionService $statutoryService;
    protected PayrollCalculatorService $payrollService;
    protected function setUp(): void {
        parent::setUp();
        $this->statutoryService = new StatutoryDeductionService();
        $this->payrollService = new PayrollCalculatorService($this->statutoryService);
    }
    public function test_sss_contribution_brackets_under_ra_11199(): void {
        $belowFloor = $this->statutoryService->calculateSss(3500.00);
        $this->assertEquals(180.00, $belowFloor['ee']);
        $this->assertEquals(380.00, $belowFloor['er']);
        $this->assertEquals(560.00, $belowFloor['total']);
        $standard = $this->statutoryService->calculateSss(15000.00);
        $this->assertEquals(675.00, $standard['ee']);
        $this->assertEquals(1425.00, $standard['er']);
        $this->assertEquals(2100.00, $standard['total']);
        $aboveCeiling = $this->statutoryService->calculateSss(45000.00);
        $this->assertEquals(1350.00, $aboveCeiling['ee']);
        $this->assertEquals(2850.00, $aboveCeiling['er']);
        $this->assertEquals(4200.00, $aboveCeiling['total']);
    }
    public function test_philhealth_contribution_brackets_under_ra_11223(): void {
        $belowFloor = $this->statutoryService->calculatePhilHealth(8000.00);
        $this->assertEquals(250.00, $belowFloor['ee']);
        $this->assertEquals(250.00, $belowFloor['er']);
        $this->assertEquals(500.00, $belowFloor['total']);
        $standard = $this->statutoryService->calculatePhilHealth(20000.00);
        $this->assertEquals(500.00, $standard['ee']);
        $this->assertEquals(500.00, $standard['er']);
        $this->assertEquals(1000.00, $standard['total']);
        $aboveCeiling = $this->statutoryService->calculatePhilHealth(150000.00);
        $this->assertEquals(2500.00, $aboveCeiling['ee']);
        $this->assertEquals(2500.00, $aboveCeiling['er']);
        $this->assertEquals(5000.00, $aboveCeiling['total']);
    }
    public function test_pagibig_contribution_under_hdmf_circular_460(): void {
        $standard = $this->statutoryService->calculatePagIbig(10000.00);
        $this->assertEquals(200.00, $standard['ee']);
        $this->assertEquals(200.00, $standard['er']);
        $this->assertEquals(400.00, $standard['total']);
        $high = $this->statutoryService->calculatePagIbig(50000.00);
        $this->assertEquals(200.00, $high['ee']);
        $this->assertEquals(200.00, $high['er']);
        $this->assertEquals(400.00, $high['total']);
    }
    public function test_bir_train_law_withholding_tax_brackets(): void {
        $this->assertEquals(0.00, $this->statutoryService->calculateWithholdingTax(18000.00));
        $this->assertEquals(0.00, $this->statutoryService->calculateWithholdingTax(20833.33));
        $this->assertEquals(625.00, $this->statutoryService->calculateWithholdingTax(25000.00));
        $this->assertEquals(3208.33, $this->statutoryService->calculateWithholdingTax(40000.00));
        $this->assertEquals(11875.00, $this->statutoryService->calculateWithholdingTax(80000.00));
        $this->assertEquals(43541.67, $this->statutoryService->calculateWithholdingTax(200000.00));
        $this->assertEquals(195208.34, $this->statutoryService->calculateWithholdingTax(700000.00));
    }
    public function test_calculate_all_deductions_aggregates_taxable_income_and_totals(): void {
        $baseSalary = 30000.00;
        $grossTaxablePay = 32000.00;
        $result = $this->statutoryService->calculateAll($baseSalary, $grossTaxablePay);
        $this->assertEquals(32000.00, $result['gross_pay']);
        $this->assertEquals(1350.00, $result['sss_ee']);
        $this->assertEquals(2850.00, $result['sss_er']);
        $this->assertEquals(750.00, $result['philhealth_ee']);
        $this->assertEquals(750.00, $result['philhealth_er']);
        $this->assertEquals(200.00, $result['pagibig_ee']);
        $this->assertEquals(200.00, $result['pagibig_er']);
        $this->assertEquals(2300.00, $result['total_statutory_ee']);
        $this->assertEquals(3800.00, $result['total_statutory_er']);
        $this->assertEquals(29700.00, $result['taxable_income']);
        $this->assertEquals(1330.00, $result['withholding_tax']);
        $this->assertEquals(3630.00, $result['total_employee_deductions']);
        $this->assertEquals(3800.00, $result['total_employer_contributions']);
    }
    public function test_payroll_calculator_preserves_attendance_only_when_disabled(): void {
        $seller = User::factory()->artisanApproved()->create(['payroll_working_days' => 20, 'overtime_multiplier' => 1.50, 'enable_statutory_deductions' => false]);
        $employee = Employee::create(['user_id' => $seller->id, 'name' => 'Maria Clara', 'role' => 'Weaver', 'salary' => 20000.00, 'status' => 'Active', 'join_date' => now(config('app.timezone'))->subMonths(2)]);
        $inputs = ['absences_days' => 1, 'undertime_hours' => 2, 'overtime_hours' => 4];
        $row = $this->payrollService->calculateEmployeeRow($employee, $inputs, $seller);
        $this->assertEquals(19500.00, $row['net_pay']);
        $this->assertEquals(0.00, $row['sss_ee']);
        $this->assertEquals(0.00, $row['philhealth_ee']);
        $this->assertEquals(0.00, $row['pagibig_ee']);
        $this->assertEquals(0.00, $row['withholding_tax']);
        $this->assertEquals(0.00, $row['total_statutory_ee']);
        $this->assertEquals(0.00, $row['total_statutory_er']);
    }
    public function test_payroll_calculator_applies_statutory_deductions_when_enabled(): void {
        $seller = User::factory()->artisanApproved()->create(['payroll_working_days' => 20, 'overtime_multiplier' => 1.25, 'enable_statutory_deductions' => true]);
        $employee = Employee::create(['user_id' => $seller->id, 'name' => 'Crisostomo Ibarra', 'role' => 'Pottery Master', 'salary' => 30000.00, 'status' => 'Active', 'join_date' => now(config('app.timezone'))->subMonths(3)]);
        $inputs = ['absences_days' => 0, 'undertime_hours' => 0, 'overtime_hours' => 0];
        $row = $this->payrollService->calculateEmployeeRow($employee, $inputs, $seller);
        $this->assertEquals(30000.00, $row['gross_pay']);
        $this->assertEquals(1350.00, $row['sss_ee']);
        $this->assertEquals(2850.00, $row['sss_er']);
        $this->assertEquals(750.00, $row['philhealth_ee']);
        $this->assertEquals(750.00, $row['philhealth_er']);
        $this->assertEquals(200.00, $row['pagibig_ee']);
        $this->assertEquals(200.00, $row['pagibig_er']);
        $this->assertEquals(2300.00, $row['total_statutory_ee']);
        $this->assertEquals(3800.00, $row['total_statutory_er']);
        $this->assertEquals(27700.00, $row['taxable_income']);
        $this->assertEquals(1030.00, $row['withholding_tax']);
        $this->assertEquals(26670.00, $row['net_pay']);
    }
    public function test_seller_can_toggle_statutory_deductions_via_hr_settings(): void {
        $seller = User::factory()->artisanApproved()->create(['premium_tier' => 'premium', 'payroll_working_days' => 22, 'enable_statutory_deductions' => false]);
        $seller->modules_enabled = ['hr' => true];
        $seller->save();
        $this->actingAs($seller);
        $response = $this->post(route('hr.settings'), ['payroll_working_days' => 22, 'standard_workday_hours' => 8, 'overtime_multiplier' => 1.25, 'enable_statutory_deductions' => true]);
        $response->assertSessionHasNoErrors();
        $this->assertTrue((bool) $seller->fresh()->enable_statutory_deductions);
        $response2 = $this->post(route('hr.settings'), ['payroll_working_days' => 22, 'standard_workday_hours' => 8, 'overtime_multiplier' => 1.25, 'enable_statutory_deductions' => false]);
        $response2->assertSessionHasNoErrors();
        $this->assertFalse((bool) $seller->fresh()->enable_statutory_deductions);
    }
    public function test_payroll_generation_persists_statutory_deductions_in_database(): void {
        $seller = User::factory()->artisanApproved()->create(['premium_tier' => 'premium', 'payroll_working_days' => 20, 'enable_statutory_deductions' => true]);
        $seller->modules_enabled = ['hr' => true];
        $seller->save();
        $employee = Employee::create(['user_id' => $seller->id, 'name' => 'Basilio', 'role' => 'Apprentice', 'salary' => 20000.00, 'status' => 'Active', 'join_date' => now(config('app.timezone'))->subMonths(1)]);
        $this->actingAs($seller);
        $response = $this->post(route('hr.generate'), [
            'month' => 'November 2026',
            'items' => [
                ['employee_id' => $employee->id, 'absences_days' => 0, 'paid_leave_days' => 0, 'undertime_hours' => 0, 'overtime_hours' => 0, 'rest_day_ot_hours' => 0, 'holiday_ot_hours' => 0],
            ],
        ]);
        $response->assertSessionHasNoErrors();
        $payroll = Payroll::where('user_id', $seller->id)->latest('id')->first();
        $this->assertNotNull($payroll);
        $item = PayrollItem::where('payroll_id', $payroll->id)->first();
        $this->assertNotNull($item);
        $this->assertEquals(20000.00, (float) $item->gross_pay);
        $this->assertEquals(900.00, (float) $item->sss_ee);
        $this->assertEquals(1900.00, (float) $item->sss_er);
        $this->assertEquals(500.00, (float) $item->philhealth_ee);
        $this->assertEquals(500.00, (float) $item->philhealth_er);
        $this->assertEquals(200.00, (float) $item->pagibig_ee);
        $this->assertEquals(200.00, (float) $item->pagibig_er);
        $this->assertEquals(0.00, (float) $item->withholding_tax);
        $this->assertEquals(18400.00, (float) $item->taxable_income);
        $this->assertEquals(18400.00, (float) $item->net_pay);
        $serialized = HREmployeeLoader::serializePayrollRun($payroll, $seller);
        $this->assertEquals(1600.00, $serialized['summary']['statutory_deductions']);
        $this->assertEquals(1600.00, $serialized['summary']['deductions']);
        $this->assertEquals(2600.00, $serialized['summary']['employer_contributions']);
        $this->assertEquals(18400.00, $serialized['summary']['net_pay']);
        $this->assertEquals($serialized['summary']['net_pay'], $serialized['summary']['base_pay'] + $serialized['summary']['overtime'] - $serialized['summary']['deductions']);
    }
    public function test_serialized_payroll_run_preserves_statutory_fields_when_employee_is_deleted(): void {
        $seller = User::factory()->artisanApproved()->create(['payroll_working_days' => 20, 'enable_statutory_deductions' => true]);
        $employee = Employee::create(['user_id' => $seller->id, 'name' => 'Ghost Employee', 'role' => 'Former Potter', 'salary' => 20000.00, 'status' => 'Active', 'join_date' => now(config('app.timezone'))->subMonths(6)]);
        $payroll = Payroll::create(['user_id' => $seller->id, 'month' => 'December 2026', 'status' => 'Paid', 'total_amount' => 18400.00, 'employee_count' => 1]);
        $item = PayrollItem::create([
            'payroll_id' => $payroll->id,
            'employee_id' => $employee->id,
            'base_salary' => 20000.00,
            'days_worked' => 20,
            'absences_days' => 0,
            'gross_pay' => 20000.00,
            'taxable_income' => 18400.00,
            'sss_ee' => 900.00,
            'sss_er' => 1900.00,
            'philhealth_ee' => 500.00,
            'philhealth_er' => 500.00,
            'pagibig_ee' => 200.00,
            'pagibig_er' => 200.00,
            'withholding_tax' => 0.00,
            'deductions' => 1600.00,
            'net_pay' => 18400.00,
        ]);
        $item->setRelation('employee', null);
        $payroll->setRelation('items', collect([$item]));
        $serialized = HREmployeeLoader::serializePayrollRun($payroll, $seller);
        $lineItem = $serialized['line_items'][0];
        $this->assertEquals(900.00, $lineItem['sss_ee']);
        $this->assertEquals(1900.00, $lineItem['sss_er']);
        $this->assertEquals(500.00, $lineItem['philhealth_ee']);
        $this->assertEquals(500.00, $lineItem['philhealth_er']);
        $this->assertEquals(200.00, $lineItem['pagibig_ee']);
        $this->assertEquals(200.00, $lineItem['pagibig_er']);
        $this->assertEquals(1600.00, $lineItem['total_statutory_ee']);
        $this->assertEquals(2600.00, $lineItem['total_statutory_er']);
        $this->assertEquals(1600.00, $serialized['summary']['statutory_deductions']);
        $this->assertEquals(2600.00, $serialized['summary']['employer_contributions']);
    }
    public function test_accounting_csv_export_includes_employer_share(): void {
        $seller = User::factory()->artisanApproved()->create(['premium_tier' => 'premium', 'payroll_working_days' => 20, 'enable_statutory_deductions' => true]);
        $seller->modules_enabled = ['hr' => true, 'accounting' => true];
        $seller->save();
        $employee = Employee::create(['user_id' => $seller->id, 'name' => 'Simoun', 'role' => 'Master Gemologist', 'salary' => 30000.00, 'status' => 'Active', 'join_date' => now(config('app.timezone'))->subMonths(1)]);
        $payroll = Payroll::create(['user_id' => $seller->id, 'month' => 'January 2027', 'status' => 'Pending', 'total_amount' => 26670.00, 'employee_count' => 1]);
        PayrollItem::create([
            'payroll_id' => $payroll->id,
            'employee_id' => $employee->id,
            'base_salary' => 30000.00,
            'days_worked' => 20,
            'absences_days' => 0,
            'gross_pay' => 30000.00,
            'taxable_income' => 27700.00,
            'sss_ee' => 1350.00,
            'sss_er' => 2850.00,
            'philhealth_ee' => 750.00,
            'philhealth_er' => 750.00,
            'pagibig_ee' => 200.00,
            'pagibig_er' => 200.00,
            'withholding_tax' => 1030.00,
            'deductions' => 3330.00,
            'net_pay' => 26670.00,
        ]);
        $response = $this->actingAs($seller)->get(route('accounting.export'));
        $response->assertOk();
        $content = $response->streamedContent();
        $this->assertStringContainsString('Employer Share', $content);
        $this->assertStringContainsString('3800', $content);
    }
    public function test_serialized_payroll_run_preserves_statutory_deductions_when_seller_disables_setting_later(): void {
        $seller = User::factory()->artisanApproved()->create(['payroll_working_days' => 20, 'enable_statutory_deductions' => true]);
        $employee = Employee::create(['user_id' => $seller->id, 'name' => 'Crisostomo Ibarra', 'role' => 'Master Jeweler', 'salary' => 20000.00, 'status' => 'Active', 'join_date' => now(config('app.timezone'))->subMonths(1)]);
        $payroll = Payroll::create(['user_id' => $seller->id, 'month' => 'February 2027', 'status' => 'Pending', 'total_amount' => 18400.00, 'employee_count' => 1]);
        PayrollItem::create([
            'payroll_id' => $payroll->id,
            'employee_id' => $employee->id,
            'base_salary' => 20000.00,
            'days_worked' => 20,
            'absences_days' => 0,
            'gross_pay' => 20000.00,
            'taxable_income' => 18400.00,
            'sss_ee' => 900.00,
            'sss_er' => 1900.00,
            'philhealth_ee' => 500.00,
            'philhealth_er' => 500.00,
            'pagibig_ee' => 200.00,
            'pagibig_er' => 200.00,
            'withholding_tax' => 0.00,
            'deductions' => 1600.00,
            'net_pay' => 18400.00,
        ]);
        $seller->enable_statutory_deductions = false;
        $seller->save();
        $serialized = HREmployeeLoader::serializePayrollRun($payroll->fresh(['items.employee']), $seller);
        $lineItem = $serialized['line_items'][0];
        $this->assertEquals(900.00, $lineItem['sss_ee']);
        $this->assertEquals(500.00, $lineItem['philhealth_ee']);
        $this->assertEquals(200.00, $lineItem['pagibig_ee']);
        $this->assertEquals(1600.00, $lineItem['total_statutory_ee']);
        $this->assertEquals(2600.00, $lineItem['total_statutory_er']);
        $this->assertEquals(1600.00, $lineItem['deductions']);
        $this->assertEquals(18400.00, $lineItem['net_pay']);
        $this->assertEquals(1600.00, $serialized['summary']['statutory_deductions']);
        $this->assertEquals(2600.00, $serialized['summary']['employer_contributions']);
        $this->assertEquals(1600.00, $serialized['summary']['deductions']);
        $this->assertTrue($lineItem['meta']['statutory_enabled']);
    }
    public function test_serialized_payroll_run_preserves_legacy_payroll_when_seller_enables_setting_later(): void {
        $seller = User::factory()->artisanApproved()->create(['payroll_working_days' => 20, 'enable_statutory_deductions' => false]);
        $employee = Employee::create(['user_id' => $seller->id, 'name' => 'Elias', 'role' => 'Wood Sculptor', 'salary' => 20000.00, 'status' => 'Active', 'join_date' => now(config('app.timezone'))->subMonths(1)]);
        $payroll = Payroll::create(['user_id' => $seller->id, 'month' => 'January 2026', 'status' => 'Paid', 'total_amount' => 20000.00, 'employee_count' => 1]);
        PayrollItem::create([
            'payroll_id' => $payroll->id,
            'employee_id' => $employee->id,
            'base_salary' => 20000.00,
            'days_worked' => 20,
            'absences_days' => 0,
            'gross_pay' => null,
            'taxable_income' => null,
            'sss_ee' => null,
            'sss_er' => null,
            'philhealth_ee' => null,
            'philhealth_er' => null,
            'pagibig_ee' => null,
            'pagibig_er' => null,
            'withholding_tax' => null,
            'deductions' => 0.00,
            'net_pay' => 20000.00,
        ]);
        $seller->enable_statutory_deductions = true;
        $seller->save();
        $serialized = HREmployeeLoader::serializePayrollRun($payroll->fresh(['items.employee']), $seller);
        $lineItem = $serialized['line_items'][0];
        $this->assertEquals(0.00, $lineItem['sss_ee']);
        $this->assertEquals(0.00, $lineItem['philhealth_ee']);
        $this->assertEquals(0.00, $lineItem['pagibig_ee']);
        $this->assertEquals(0.00, $lineItem['total_statutory_ee']);
        $this->assertEquals(0.00, $lineItem['total_statutory_er']);
        $this->assertEquals(0.00, $lineItem['deductions']);
        $this->assertEquals(20000.00, $lineItem['net_pay']);
        $this->assertEquals(0.00, $serialized['summary']['statutory_deductions']);
        $this->assertEquals(0.00, $serialized['summary']['employer_contributions']);
        $this->assertEquals(0.00, $serialized['summary']['deductions']);
        $this->assertFalse($lineItem['meta']['statutory_enabled']);
    }
}
