<?php

namespace App\Services\HR;

use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\User;
use App\Support\HRWorkflowHelper;
use Illuminate\Support\Facades\DB;

class PayrollCalculatorService
{
    protected StatutoryDeductionService $statutoryService;

    public function __construct(?StatutoryDeductionService $statutoryService = null)
    {
        $this->statutoryService = $statutoryService ?? new StatutoryDeductionService();
    }

    /**
     * Compute a payroll item for a single employee based on monthly inputs and optional attendance logs.
     *
     * @param Employee $employee
     * @param array $inputs  ['absences_days' => float, 'undertime_hours' => float, 'overtime_hours' => float]
     * @param User $seller
     * @param string|\Carbon\Carbon|null $startDate
     * @param string|\Carbon\Carbon|null $endDate
     * @return array
     */
    public function calculateEmployeeRow(Employee $employee, array $inputs, User $seller, $startDate = null, $endDate = null): array
    {
        $attendanceData = null;

        // Auto-aggregate actual attendance time-cards if date window is present
        if ($startDate && $endDate) {
            $aggregator = new AttendanceAggregatorService();
            $attendanceData = $aggregator->aggregateForPeriod($employee, $startDate, $endDate, $seller);

            if ($attendanceData['has_records']) {
                if (!array_key_exists('overtime_hours', $inputs) || $inputs['overtime_hours'] === null) {
                    $inputs['overtime_hours'] = $attendanceData['overtime_hours'];
                }
                if (!array_key_exists('undertime_hours', $inputs) || $inputs['undertime_hours'] === null) {
                    $inputs['undertime_hours'] = $attendanceData['undertime_hours'];
                }
                if (!array_key_exists('rest_day_ot_hours', $inputs) || $inputs['rest_day_ot_hours'] === null) {
                    $inputs['rest_day_ot_hours'] = $attendanceData['rest_day_ot_hours'];
                }
            }
        }

        $workingDays = max((int) ($seller->payroll_working_days ?? 22), 1);
        $factorMethod = (string) ($seller->payroll_factor_method ?? 'custom');
        $otMultiplier = (float) ($seller->overtime_multiplier ?? 1.25);
        $restDayOtMultiplier = (float) ($seller->rest_day_ot_multiplier ?? 1.69);
        $holidayOtMultiplier = (float) ($seller->holiday_ot_multiplier ?? 2.60);

        $absences = (float) ($inputs['absences_days'] ?? 0);
        $paidLeaves = (float) ($inputs['paid_leave_days'] ?? 0);
        $undertime = (float) ($inputs['undertime_hours'] ?? 0);
        $overtime = (float) ($inputs['overtime_hours'] ?? 0);
        $restDayOt = (float) ($inputs['rest_day_ot_hours'] ?? 0);
        $holidayOt = (float) ($inputs['holiday_ot_hours'] ?? 0);

        // Daily Rate calculations matching EEMR
        if ($factorMethod === '261') {
            $dailyRate = ($employee->salary * 12) / 261;
            $workingDaysCount = 261.0 / 12.0;
        } elseif ($factorMethod === '313') {
            $dailyRate = ($employee->salary * 12) / 313;
            $workingDaysCount = 313.0 / 12.0;
        } else {
            $dailyRate = $employee->salary / $workingDays;
            $workingDaysCount = (float) $workingDays;
        }

        $standardWorkdayHours = max((float) $employee->getEffectiveWorkdayHours($seller), 1.0);
        $hourlyRate = $dailyRate / $standardWorkdayHours;

        // Tiered Overtime Pay
        $overtimePay = $overtime * ($hourlyRate * $otMultiplier);
        $restDayOtPay = $restDayOt * ($hourlyRate * $restDayOtMultiplier);
        $holidayOtPay = $holidayOt * ($hourlyRate * $holidayOtMultiplier);
        $totalOtPay = $overtimePay + $restDayOtPay + $holidayOtPay;

        // Deductions (unpaid absences only)
        $absenceDeduction = $absences * $dailyRate;
        $undertimeDeduction = $undertime * $hourlyRate;
        $attendanceDeductions = $absenceDeduction + $undertimeDeduction;

        // Gross Taxable Pay = Base salary adjusted for absences & undertime + Overtime pay
        $grossTaxablePay = max(0.0, (float) $employee->salary + $totalOtPay - $attendanceDeductions);

        $isStatutoryEnabled = (bool) ($seller->enable_statutory_deductions ?? false);

        if ($isStatutoryEnabled) {
            $statutory = $this->statutoryService->calculateAll((float) $employee->salary, $grossTaxablePay);
            $netPay = max(0.0, round($grossTaxablePay - $statutory['total_statutory_ee'] - $statutory['withholding_tax'], 2));
        } else {
            $statutory = [
                'gross_pay' => round($grossTaxablePay, 2),
                'taxable_income' => null,
                'sss_ee' => 0.0,
                'sss_er' => 0.0,
                'philhealth_ee' => 0.0,
                'philhealth_er' => 0.0,
                'pagibig_ee' => 0.0,
                'pagibig_er' => 0.0,
                'total_statutory_ee' => 0.0,
                'total_statutory_er' => 0.0,
                'withholding_tax' => 0.0,
                'total_employee_deductions' => 0.0,
                'total_employer_contributions' => 0.0,
            ];
            $netPay = max(0.0, (float) $employee->salary + $totalOtPay - $attendanceDeductions);
        }

        return [
            'employee_id' => $employee->id,
            'employee_name' => $employee->name,
            'role' => $employee->role,
            'base_salary' => $employee->salary,
            'days_worked' => max(0, round($workingDaysCount - $absences, 1)),
            'absences_days' => $absences,
            'paid_leave_days' => $paidLeaves,
            'absence_deduction' => round($absenceDeduction, 2),
            'undertime_hours' => $undertime,
            'undertime_deduction' => round($undertimeDeduction, 2),
            'overtime_hours' => $overtime,
            'overtime_pay' => round($overtimePay, 2),
            'rest_day_ot_hours' => $restDayOt,
            'rest_day_ot_pay' => round($restDayOtPay, 2),
            'holiday_ot_hours' => $holidayOt,
            'holiday_ot_pay' => round($holidayOtPay, 2),
            'gross_pay' => round($grossTaxablePay, 2),
            'taxable_income' => $statutory['taxable_income'],
            'sss_ee' => $statutory['sss_ee'],
            'sss_er' => $statutory['sss_er'],
            'philhealth_ee' => $statutory['philhealth_ee'],
            'philhealth_er' => $statutory['philhealth_er'],
            'pagibig_ee' => $statutory['pagibig_ee'],
            'pagibig_er' => $statutory['pagibig_er'],
            'withholding_tax' => $statutory['withholding_tax'],
            'total_statutory_ee' => $statutory['total_statutory_ee'],
            'total_statutory_er' => $statutory['total_statutory_er'],
            'net_pay' => round($netPay, 2),
            'meta' => [
                'daily_rate' => round($dailyRate, 2),
                'hourly_rate' => round($hourlyRate, 2),
                'factor_method' => $factorMethod,
                'working_days' => $workingDaysCount,
                'overtime_multiplier' => $otMultiplier,
                'rest_day_ot_multiplier' => $restDayOtMultiplier,
                'holiday_ot_multiplier' => $holidayOtMultiplier,
                'absences' => $absences,
                'paid_leaves' => $paidLeaves,
                'overtime' => $overtime,
                'rest_day_ot' => $restDayOt,
                'holiday_ot' => $holidayOt,
                'undertime' => $undertime,
                'statutory_enabled' => $isStatutoryEnabled,
                'gross_pay' => round($grossTaxablePay, 2),
                'taxable_income' => $statutory['taxable_income'],
                'sss_ee' => $statutory['sss_ee'],
                'sss_er' => $statutory['sss_er'],
                'philhealth_ee' => $statutory['philhealth_ee'],
                'philhealth_er' => $statutory['philhealth_er'],
                'pagibig_ee' => $statutory['pagibig_ee'],
                'pagibig_er' => $statutory['pagibig_er'],
                'withholding_tax' => $statutory['withholding_tax'],
                'total_statutory_ee' => $statutory['total_statutory_ee'],
                'total_statutory_er' => $statutory['total_statutory_er'],
            ]
        ];
    }

    /**
     * Calculate multiple payroll items.
     *
     * @param array $selectedItems Array of item arrays with inputs
     * @param User $seller
     * @return array
     */
    public function calculatePayrollItems(array $selectedItems, User $seller): array
    {
        $items = [];
        $totalAmount = 0;

        $employeeIds = array_values(array_unique(array_filter(array_column($selectedItems, 'employee_id'))));
        $employeesById = Employee::where('user_id', $seller->id)
            ->whereIn('id', $employeeIds)
            ->get()
            ->keyBy('id');

        foreach ($selectedItems as $item) {
            $employee = $employeesById->get($item['employee_id']);
            if (!$employee) {
                throw (new \Illuminate\Database\Eloquent\ModelNotFoundException())->setModel(Employee::class, [$item['employee_id']]);
            }
            $calculated = $this->calculateEmployeeRow($employee, $item, $seller);

            // Structure to pass comprehensive details to frontend preview
            $items[] = [
                'employee_id' => $calculated['employee_id'],
                'employee_name' => $calculated['employee_name'],
                'role' => $calculated['role'],
                'base_salary' => $calculated['base_salary'],
                'days_worked' => $calculated['days_worked'],
                'absences_days' => $calculated['absences_days'],
                'paid_leave_days' => $calculated['paid_leave_days'],
                'absence_deduction' => $calculated['absence_deduction'],
                'undertime_hours' => $calculated['undertime_hours'],
                'undertime_deduction' => $calculated['undertime_deduction'],
                'overtime_hours' => $calculated['overtime_hours'],
                'overtime_pay' => $calculated['overtime_pay'],
                'rest_day_ot_hours' => $calculated['rest_day_ot_hours'],
                'rest_day_ot_pay' => $calculated['rest_day_ot_pay'],
                'holiday_ot_hours' => $calculated['holiday_ot_hours'],
                'holiday_ot_pay' => $calculated['holiday_ot_pay'],
                'gross_pay' => $calculated['gross_pay'],
                'taxable_income' => $calculated['taxable_income'],
                'sss_ee' => $calculated['sss_ee'],
                'sss_er' => $calculated['sss_er'],
                'philhealth_ee' => $calculated['philhealth_ee'],
                'philhealth_er' => $calculated['philhealth_er'],
                'pagibig_ee' => $calculated['pagibig_ee'],
                'pagibig_er' => $calculated['pagibig_er'],
                'withholding_tax' => $calculated['withholding_tax'],
                'total_statutory_ee' => $calculated['total_statutory_ee'],
                'total_statutory_er' => $calculated['total_statutory_er'],
                'deductions' => round(
                    $calculated['absence_deduction'] +
                    $calculated['undertime_deduction'] +
                    $calculated['total_statutory_ee'] +
                    $calculated['withholding_tax'],
                    2
                ),
                'net_pay' => $calculated['net_pay'],
                'meta' => $calculated['meta'],
            ];
            $totalAmount += $calculated['net_pay'];
        }

        return [
            'items' => $items,
            'total_amount' => round($totalAmount, 2),
        ];
    }

    /**
     * Dry run calculation response mapping.
     */
    public function dryRun(array $selectedItems, User $seller, string $month): array
    {
        $calcResults = $this->calculatePayrollItems($selectedItems, $seller);
        return [
            'success' => true,
            'data' => [
                'month' => $month,
                'total_amount' => $calcResults['total_amount'],
                'employee_count' => count($calcResults['items']),
                'items' => $calcResults['items'],
            ]
        ];
    }

    /**
     * Generate payroll in database with full transaction safety.
     */
    public function generate(array $selectedItems, User $seller, User $actor, array $validated): Payroll
    {
        return DB::transaction(function () use ($validated, $selectedItems, $seller, $actor) {
            $totalAmount = 0;
            $employeeCount = count($selectedItems);
            $sellerId = $seller->id;
            $action = $validated['action'] ?? 'submit';
            $isDraft = $action === 'draft';

            $payroll = Payroll::create(Payroll::filterSchemaCompatibleAttributes([
                'user_id' => $sellerId,
                'requested_by_user_id' => $actor->id,
                'month' => $validated['month'],
                'pay_date' => $validated['pay_date'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'total_amount' => 0,
                'employee_count' => $employeeCount,
                'status' => $isDraft ? 'Draft' : 'Pending',
                'submitted_at' => $isDraft ? null : now(config('app.timezone')),
                'is_test' => (bool) (($seller->is_test ?? false) || ($actor->is_test ?? false)),
            ]));

            $employeeIds = array_values(array_unique(array_filter(array_column($selectedItems, 'employee_id'))));
            $employeesById = Employee::where('user_id', $sellerId)
                ->whereIn('id', $employeeIds)
                ->get()
                ->keyBy('id');

            foreach ($selectedItems as $item) {
                $employee = $employeesById->get($item['employee_id']);
                if (!$employee) {
                    throw (new \Illuminate\Database\Eloquent\ModelNotFoundException())->setModel(Employee::class, [$item['employee_id']]);
                }

                $calculated = $this->calculateEmployeeRow($employee, $item, $seller);

                PayrollItem::create(PayrollItem::filterSchemaCompatibleAttributes([
                    'payroll_id' => $payroll->id,
                    'employee_id' => $employee->id,
                    'base_salary' => $calculated['base_salary'],
                    'days_worked' => round($calculated['days_worked']),
                    'absences_days' => round($calculated['absences_days']),
                    'paid_leave_days' => round($calculated['paid_leave_days']),
                    'undertime_hours' => $calculated['undertime_hours'],
                    'undertime_deduction' => $calculated['undertime_deduction'],
                    'overtime_hours' => $calculated['overtime_hours'],
                    'overtime_pay' => $calculated['overtime_pay'],
                    'rest_day_ot_hours' => $calculated['rest_day_ot_hours'],
                    'rest_day_ot_pay' => $calculated['rest_day_ot_pay'],
                    'holiday_ot_hours' => $calculated['holiday_ot_hours'],
                    'holiday_ot_pay' => $calculated['holiday_ot_pay'],
                    'absence_deduction' => $calculated['absence_deduction'],
                    'gross_pay' => $calculated['gross_pay'],
                    'taxable_income' => $calculated['taxable_income'],
                    'sss_ee' => $calculated['sss_ee'],
                    'sss_er' => $calculated['sss_er'],
                    'philhealth_ee' => $calculated['philhealth_ee'],
                    'philhealth_er' => $calculated['philhealth_er'],
                    'pagibig_ee' => $calculated['pagibig_ee'],
                    'pagibig_er' => $calculated['pagibig_er'],
                    'withholding_tax' => $calculated['withholding_tax'],
                    'bonus' => 0,
                    'net_pay' => $calculated['net_pay'],
                ]));

                $totalAmount += $calculated['net_pay'];
            }

            $payroll->update(['total_amount' => round($totalAmount, 2)]);

            if (!$isDraft) {
                HRWorkflowHelper::notifyAccountingOfPayrollRun($payroll, $seller, $validated['month'], $actor);
            }

            return $payroll;
        });
    }
}
