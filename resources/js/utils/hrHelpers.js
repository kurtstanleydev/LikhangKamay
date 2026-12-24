import React from 'react';
export const FALLBACK_ROLE_PRESETS = [
    { key: 'hr', label: 'Employees & Payroll', description: 'Employee records, payroll prep, and workspace access coordination.', modules: ['hr'] },
    { key: 'accounting', label: 'Finance Review', description: 'Business funds, payroll approval, and finance visibility.', modules: ['accounting'] },
    { key: 'procurement', label: 'Materials & Restocking', description: 'Supply tracking, material requests, and restock coordination.', modules: ['procurement', 'stock_requests'] },
    { key: 'customer_support', label: 'Customer Care', description: 'Orders, buyer messages, and customer review handling.', modules: ['orders', 'messages', 'reviews'] },
    { key: 'custom', label: 'Custom Access', description: 'Configure individual module permissions manually.', modules: [] },
];
export const MODULE_PERMISSION_LEVELS = [
    { key: 'read_only', label: 'Read Only', description: 'Can open this capability and view its records.' },
    { key: 'can_edit', label: 'Can Edit', description: 'Can create, update, and act inside this capability.' },
];
export const FALLBACK_MODULES = [
    { key: 'overview', label: 'Overview', description: 'Seller dashboard overview.' },
    { key: 'products', label: 'Products', description: 'Product manager and stock actions.' },
    { key: 'analytics', label: 'Analytics', description: 'Sales and product performance reports.' },
    { key: '3d', label: '3D Models', description: '3D model uploads and management.' },
    { key: 'orders', label: 'Orders', description: 'Order processing and status updates.' },
    { key: 'messages', label: 'Messages', description: 'Buyer inbox and seller order conversations.' },
    { key: 'team_messages', label: 'Team Inbox', description: 'Internal seller workspace conversations.' },
    { key: 'reviews', label: 'Reviews', description: 'Customer review replies and moderation.' },
    { key: 'shop_settings', label: 'Shop Settings', description: 'Seller storefront profile settings.' },
    { key: 'hr', label: 'Employees & Payroll', description: 'Employee records, payroll prep, and workspace access management.' },
    { key: 'accounting', label: 'Finance Approvals', description: 'Finance review, fund visibility, and payroll approval.' },
    { key: 'procurement', label: 'Materials & Supplies', description: 'Material tracking, supply inventory, and restock workflows.' },
    { key: 'stock_requests', label: 'Restock Requests', description: 'Restock request tracking.' },
];
export const STAFF_ACCESS_EVENT_LABELS = { login_created: 'Login Created', login_updated: 'Access Updated', login_suspended: 'Access Suspended', login_restored: 'Access Restored', login_removed: 'Login Removed' };
export const DEFAULT_EMPLOYEE_ROLE = 'Potter';
export const EMPLOYEE_ROLE_OPTIONS = ['Potter', 'Assistant', 'Packer', 'Logistics & Driver', 'Logistics / Driver', 'Artist'];
export const pesoFormatter = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', minimumFractionDigits: 0, maximumFractionDigits: 0 });
export const precisePesoFormatter = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', minimumFractionDigits: 2, maximumFractionDigits: 2 });
export const formatPeso = (value) => pesoFormatter.format(Number(value || 0));
export const formatPrecisePeso = (value) => precisePesoFormatter.format(Number(value || 0));
export const formatShortDate = (value) => value ? new Intl.DateTimeFormat('en-PH', { month: 'short', day: 'numeric', year: 'numeric' }).format(new Date(value)) : '-';
export const formatShortDateSafe = formatShortDate;
export const formatTime12h = (timeStr) => {
    if (!timeStr) return null;
    const parts = String(timeStr).split(':');
    if (parts.length < 2) return timeStr;
    const hour = parseInt(parts[0], 10);
    const minute = parts[1];
    const ampm = hour >= 12 ? 'PM' : 'AM';
    const hour12 = hour % 12 || 12;
    return `${hour12}:${minute} ${ampm}`;
};
export const getEmployeeShiftLabel = (emp) => {
    const start = formatTime12h(emp?.shift_start_time) || '8:00 AM';
    const end = formatTime12h(emp?.shift_end_time) || '5:00 PM';
    return `${start} – ${end}`;
};
export const formatAttendanceTime = (value, fallback = 'No clock-in yet') => value ? new Intl.DateTimeFormat('en-PH', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }).format(new Date(value)) : fallback;
export const formatAttendanceDateLabel = (value) => value
    ? new Intl.DateTimeFormat('en-PH', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
      }).format(new Date(`${value}T12:00:00`))
    : '-';
export const formatAttendanceDateLabelSafe = formatAttendanceDateLabel;
export const formatWorkedHoursCount = (minutes) => {
    const hours = Number(minutes || 0) / 60;
    if (hours <= 0) { return '0'; }
    const rounded = Math.round(hours * 10) / 10;
    return Number.isInteger(rounded) ? `${rounded}` : rounded.toFixed(1).replace(/\.0$/, '');
};
export const formatWorkedHoursLabel = (minutes) => {
    const totalMinutes = Number(minutes || 0);
    if (totalMinutes <= 0) { return '0h'; }
    const hours = Math.floor(totalMinutes / 60);
    const remainingMinutes = totalMinutes % 60;
    if (hours === 0) {
        return `${remainingMinutes}m`;
    }
    if (remainingMinutes === 0) {
        return `${hours}h`;
    }
    return `${hours}h ${remainingMinutes}m`;
};
export const formatRelativeAuditTime = (value) => {
    if (!value) { return 'Just now'; }
    const seconds = Math.max(1, Math.round((Date.now() - new Date(value).getTime()) / 1000));
    if (seconds < 60) { return 'Just now'; }
    const minutes = Math.floor(seconds / 60);
    if (minutes < 60) {
        return `${minutes}m ago`;
    }
    const hours = Math.floor(minutes / 60);
    if (hours < 24) {
        return `${hours}h ago`;
    }
    const days = Math.floor(hours / 24);
    if (days < 7) {
        return `${days}d ago`;
    }
    return formatShortDateSafe(value);
};
export const formatWorkedHoursSummary = (attendance) => {
    const days = Number(attendance?.days_worked || 0);
    const dayLabel = days === 1 ? 'day' : 'days';
    return `${formatWorkedHoursCount(attendance?.worked_minutes)} worked hours (${days} ${dayLabel})`;
};
export const buildAttendanceCalendarWeeks = (calendarDays = []) => {
    if (!calendarDays.length) { return []; }
    const leadingEmptyDays = Array.from(
        { length: Number(calendarDays[0]?.weekday_index || 0) },
        (_, index) => ({ key: `leading-${index}`, empty: true })
    );
    const cells = [...leadingEmptyDays, ...calendarDays.map((day) => ({ ...day, key: day.date, empty: false }))];
    while (cells.length % 7 !== 0) {
        cells.push({ key: `trailing-${cells.length}`, empty: true });
    }
    return Array.from({ length: Math.ceil(cells.length / 7) }, (_, index) =>
        cells.slice(index * 7, index * 7 + 7)
    );
};
export const normalizeModulePermissionLevel = (value) => {
    if (value === 'can_edit' || value === 'update_access' || value === 'full_access' || value === true) { return 'can_edit'; }
    if (value === 'read_only') { return 'read_only'; }
    return null;
};
export const summarizeModulePermissions = (modulePermissions = {}) => {
    const values = Object.values(modulePermissions)
        .map((value) => normalizeModulePermissionLevel(value))
        .filter(Boolean);
    const readOnlyCount = values.filter((value) => value === 'read_only').length;
    const canEditCount = values.filter((value) => value === 'can_edit').length;
    return { readOnlyCount, canEditCount, enabledCount: readOnlyCount + canEditCount };
};
export const humanizePreset = (value) => {
    if (!value) return 'Custom';
    return String(value)
        .replace(/_/g, ' ')
        .replace(/\b\w/g, (char) => char.toUpperCase());
};
export const getLoginAccessStatus = (loginAccount) => {
    if (!loginAccount) {
        return { label: 'No Login', className: 'border-stone-200 bg-stone-100 text-stone-600', dotClassName: 'bg-stone-400' };
    }
    if (loginAccount.plan_workspace_suspended) {
        return { label: 'Plan Suspended', className: 'border-amber-200 bg-amber-50 text-amber-700', dotClassName: 'bg-amber-500' };
    }
    if (loginAccount.workspace_access_enabled === false) {
        return { label: 'Suspended', className: 'border-red-200 bg-red-50 text-red-700', dotClassName: 'bg-red-500' };
    }
    if (loginAccount.is_verified) {
        if (loginAccount.must_change_password) {
            return { label: 'Password Reset', className: 'border-amber-200 bg-amber-50 text-amber-700', dotClassName: 'bg-amber-500' };
        }
        return { label: 'Active', className: 'border-[#E7D8C9] bg-[#FCF7F2] text-clay-700', dotClassName: 'bg-clay-500' };
    }
    return { label: 'Pending', className: 'border-stone-200 bg-stone-100 text-stone-700', dotClassName: 'bg-stone-400' };
};
export const getAttendanceStatus = (attendance) => {
    if (!attendance?.has_attendance_source) {
        return { label: 'Schedule-Based', className: 'border-stone-200 bg-stone-100 text-stone-700', dotClassName: 'bg-stone-500', note: 'Weekly shift schedule' };
    }
    if (attendance?.open_session || attendance?.current_state === 'clocked_in') {
        return { label: 'Clocked In', className: 'border-emerald-200 bg-emerald-50 text-emerald-700', dotClassName: 'bg-emerald-500 animate-pulse', note: 'Session active now' };
    }
    if (attendance?.current_state === 'paused') {
        return { label: 'Paused', className: 'border-amber-200 bg-amber-50 text-amber-700', dotClassName: 'bg-amber-500', note: 'Will resume on next login' };
    }
    if (attendance?.current_state === 'clocked_out') {
        return { label: 'Clocked Out', className: 'border-stone-200 bg-stone-100 text-stone-700', dotClassName: 'bg-stone-400', note: 'Last session closed' };
    }
    return { label: 'No Attendance', className: 'border-stone-200 bg-stone-100 text-stone-600', dotClassName: 'bg-stone-400', note: 'No sessions yet' };
};
export const getEmployeeDirectoryStatus = (employee, attendanceStatus) => {
    const normalizedStatus = String(employee?.status || '').trim().toLowerCase();
    if (normalizedStatus && normalizedStatus !== 'active') {
        if (normalizedStatus === 'pending') {
            return { label: 'Pending', className: 'border-amber-200 bg-amber-50 text-amber-700', dotClassName: 'bg-amber-500' };
        }
        if (normalizedStatus === 'inactive' || normalizedStatus === 'suspended') {
            return { label: employee.status, className: 'border-red-200 bg-red-50 text-red-700', dotClassName: 'bg-red-500' };
        }
        return { label: employee.status, className: 'border-stone-200 bg-stone-100 text-stone-700', dotClassName: 'bg-stone-400' };
    }
    if (employee?.attendance?.has_attendance_source) {
        return { label: attendanceStatus.label, className: attendanceStatus.className, dotClassName: attendanceStatus.dotClassName || 'bg-stone-400' };
    }
    return { label: 'Active', className: 'border-emerald-200 bg-emerald-50 text-emerald-700', dotClassName: 'bg-emerald-500' };
};
export const calculateSss = (monthlySalary) => {
    const salary = Number(monthlySalary) || 0;
    if (salary <= 0) return { ee: 0, er: 0, total: 0, msc: 0 };
    const msc = Math.min(30000, Math.max(4000, salary));
    const ee = Math.min(1350, Math.round(msc * 0.045 * 100) / 100);
    const er = Math.min(2850, Math.round(msc * 0.095 * 100) / 100);
    return { ee, er, total: Math.round((ee + er) * 100) / 100, msc };
};
export const calculatePhilHealth = (monthlySalary) => {
    const salary = Number(monthlySalary) || 0;
    if (salary <= 0) return { ee: 0, er: 0, total: 0 };
    const clamped = Math.min(100000, Math.max(10000, salary));
    const ee = Math.round(clamped * 0.025 * 100) / 100;
    const er = Math.round(clamped * 0.025 * 100) / 100;
    return { ee, er, total: Math.round((ee + er) * 100) / 100 };
};
export const calculatePagIbig = (monthlySalary) => {
    const salary = Number(monthlySalary) || 0;
    if (salary <= 0) return { ee: 0, er: 0, total: 0 };
    const ee = Math.min(200, Math.round(salary * 0.02 * 100) / 100);
    const er = Math.min(200, Math.round(salary * 0.02 * 100) / 100);
    return { ee, er, total: Math.round((ee + er) * 100) / 100 };
};
export const calculateWithholdingTax = (taxableIncome) => {
    const income = Number(taxableIncome) || 0;
    if (income <= 20833.33) return 0;
    if (income <= 33333.33) return Math.round((income - 20833.33) * 0.15 * 100) / 100;
    if (income <= 66666.67) return Math.round((1875.00 + (income - 33333.33) * 0.20) * 100) / 100;
    if (income <= 166666.67) return Math.round((8541.67 + (income - 66666.67) * 0.25) * 100) / 100;
    if (income <= 666666.67) return Math.round((33541.67 + (income - 166666.67) * 0.30) * 100) / 100;
    return Math.round((183541.67 + (income - 666666.67) * 0.35) * 100) / 100;
};
export const calculateStatutoryDeductions = (baseSalary, grossTaxablePay) => {
    const salary = Number(baseSalary) || 0;
    const gross = Number(grossTaxablePay) || 0;
    const sss = calculateSss(salary);
    const philHealth = calculatePhilHealth(salary);
    const pagIbig = calculatePagIbig(salary);
    const totalStatutoryEe = Math.round((sss.ee + philHealth.ee + pagIbig.ee) * 100) / 100;
    const totalStatutoryEr = Math.round((sss.er + philHealth.er + pagIbig.er) * 100) / 100;
    const taxableIncome = Math.max(0, Math.round((gross - totalStatutoryEe) * 100) / 100);
    const withholdingTax = calculateWithholdingTax(taxableIncome);
    return {
        grossPay: gross,
        taxableIncome,
        sssEe: sss.ee,
        sssEr: sss.er,
        philhealthEe: philHealth.ee,
        philhealthEr: philHealth.er,
        pagibigEe: pagIbig.ee,
        pagibigEr: pagIbig.er,
        totalStatutoryEe,
        totalStatutoryEr,
        withholdingTax,
        totalEmployeeDeductions: Math.round((totalStatutoryEe + withholdingTax) * 100) / 100,
        totalEmployerContributions: totalStatutoryEr,
    };
};
export const calculateNetPay = (item, sellerSettings = {}) => {
    if (!item) return 0;
    const workingDays = sellerSettings.payroll_working_days || 22;
    const factorMethod = sellerSettings.payroll_factor_method || 'custom';
    const otMultiplier = sellerSettings.overtime_multiplier || 1.25;
    const restDayOtMultiplier = sellerSettings.rest_day_ot_multiplier || 1.69;
    const holidayOtMultiplier = sellerSettings.holiday_ot_multiplier || 2.60;
    let dailyRate = 0;
    if (factorMethod === '261') {
        dailyRate = (item.salary * 12) / 261;
    } else if (factorMethod === '313') {
        dailyRate = (item.salary * 12) / 313;
    } else { dailyRate = item.salary / workingDays; }
    const standardWorkdayHours = Number(sellerSettings.standard_workday_hours) || 8.0;
    const hourlyRate = dailyRate / standardWorkdayHours;
    const regularOtPay = (Number(item.overtime_hours) || 0) * (hourlyRate * otMultiplier);
    const restDayOtPay = (Number(item.rest_day_ot_hours) || 0) * (hourlyRate * restDayOtMultiplier);
    const holidayOtPay = (Number(item.holiday_ot_hours) || 0) * (hourlyRate * holidayOtMultiplier);
    const otPay = regularOtPay + restDayOtPay + holidayOtPay;
    const absenceDeduction = (Number(item.absences_days) || 0) * dailyRate;
    const undertimeDeduction = (Number(item.undertime_hours) || 0) * hourlyRate;
    const grossTaxablePay = Math.max(0, item.salary + otPay - absenceDeduction - undertimeDeduction);
    if (sellerSettings.enable_statutory_deductions) {
        const statutory = calculateStatutoryDeductions(item.salary, grossTaxablePay);
        const net = grossTaxablePay - statutory.totalStatutoryEe - statutory.withholdingTax;
        return net > 0 ? Math.round(net * 100) / 100 : 0;
    }
    const net = item.salary + otPay - absenceDeduction - undertimeDeduction;
    return net > 0 ? Math.round(net * 100) / 100 : 0;
};
export const calculatePayrollBreakdown = (item, sellerSettings = {}) => {
    if (!item) return null;
    const workingDays = sellerSettings.payroll_working_days || 22;
    const factorMethod = sellerSettings.payroll_factor_method || 'custom';
    const otMultiplier = sellerSettings.overtime_multiplier || 1.25;
    const restDayOtMultiplier = sellerSettings.rest_day_ot_multiplier || 1.69;
    const holidayOtMultiplier = sellerSettings.holiday_ot_multiplier || 2.60;
    let dailyRate = 0;
    let formulaText = '';
    if (factorMethod === '261') {
        dailyRate = (item.salary * 12) / 261;
        formulaText = `(₱${item.salary.toLocaleString()} * 12) / 261`;
    } else if (factorMethod === '313') {
        dailyRate = (item.salary * 12) / 313;
        formulaText = `(₱${item.salary.toLocaleString()} * 12) / 313`;
    } else {
        dailyRate = item.salary / workingDays;
        formulaText = `₱${item.salary.toLocaleString()} / ${workingDays}`;
    }
    const standardWorkdayHours = Number(sellerSettings.standard_workday_hours) || 8.0;
    const hourlyRate = dailyRate / standardWorkdayHours;
    const regularOtRate = hourlyRate * otMultiplier;
    const restDayOtRate = hourlyRate * restDayOtMultiplier;
    const holidayOtRate = hourlyRate * holidayOtMultiplier;
    const regularOtPay = (Number(item.overtime_hours) || 0) * regularOtRate;
    const restDayOtPay = (Number(item.rest_day_ot_hours) || 0) * restDayOtRate;
    const holidayOtPay = (Number(item.holiday_ot_hours) || 0) * holidayOtRate;
    const totalOtPay = regularOtPay + restDayOtPay + holidayOtPay;
    const absenceDeduction = (Number(item.absences_days) || 0) * dailyRate;
    const undertimeDeduction = (Number(item.undertime_hours) || 0) * hourlyRate;
    const grossTaxablePay = Math.max(0, item.salary + totalOtPay - absenceDeduction - undertimeDeduction);
    const isStatutoryEnabled = Boolean(sellerSettings.enable_statutory_deductions);
    const statutory = calculateStatutoryDeductions(item.salary, grossTaxablePay);
    let net = item.salary + totalOtPay - absenceDeduction - undertimeDeduction;
    if (isStatutoryEnabled) { net = grossTaxablePay - statutory.totalStatutoryEe - statutory.withholdingTax; }
    return {
        dailyRate,
        hourlyRate,
        formulaText,
        regularOtRate,
        restDayOtRate,
        holidayOtRate,
        regularOtPay,
        restDayOtPay,
        holidayOtPay,
        totalOtPay,
        absenceDeduction,
        undertimeDeduction,
        grossTaxablePay: Math.round(grossTaxablePay * 100) / 100,
        isStatutoryEnabled,
        sssEe: statutory.sssEe,
        sssEr: statutory.sssEr,
        philhealthEe: statutory.philhealthEe,
        philhealthEr: statutory.philhealthEr,
        pagibigEe: statutory.pagibigEe,
        pagibigEr: statutory.pagibigEr,
        totalStatutoryEe: statutory.totalStatutoryEe,
        totalStatutoryEr: statutory.totalStatutoryEr,
        taxableIncome: statutory.taxableIncome,
        withholdingTax: statutory.withholdingTax,
        totalEmployeeDeductions: Math.round((absenceDeduction + undertimeDeduction + (isStatutoryEnabled ? statutory.totalEmployeeDeductions : 0)) * 100) / 100,
        net: net > 0 ? Math.round(net * 100) / 100 : 0
    };
};
export const modalFieldClass = 'w-full rounded-xl border-stone-200 bg-white px-3.5 py-2.5 text-sm text-stone-700 placeholder-stone-400 shadow-none transition focus:border-clay-500 focus:ring-clay-500';
export const modalFieldWithIconClass = `${modalFieldClass} pr-11`;
export const modalSelectClass = 'w-full rounded-xl border-stone-200 bg-white px-3.5 py-2.5 text-sm text-stone-700 shadow-none transition focus:border-clay-500 focus:ring-clay-500';
export const modalCloseButtonClass = 'inline-flex h-9 w-9 items-center justify-center rounded-xl border border-stone-200 text-stone-400 transition hover:border-stone-300 hover:text-stone-700';
export const buildModuleSelection = (presetKey, rolePresets = FALLBACK_ROLE_PRESETS, availableModules = FALLBACK_MODULES) => {
    const preset = rolePresets.find((item) => item.key === presetKey) || rolePresets.find((item) => item.key === 'custom');
    const presetModules = new Set(preset?.modules || []);
    return availableModules.reduce((acc, module) => {
        acc[module.key] = presetModules.has(module.key) ? 'can_edit' : null;
        return acc;
    }, {});
};
export const getModuleSelectionFromLogin = (loginAccount, presetKey, rolePresets = FALLBACK_ROLE_PRESETS, availableModules = FALLBACK_MODULES) => {
    const defaultSelection = buildModuleSelection(presetKey, rolePresets, availableModules);
    return availableModules.reduce((acc, module) => {
        const explicitValue = loginAccount?.module_permissions?.[module.key];
        acc[module.key] = normalizeModulePermissionLevel(explicitValue) ?? defaultSelection[module.key] ?? null;
        return acc;
    }, {});
};
export const generateRandomEmployeeId = () => {
    const randomNum = Math.floor(100000 + Math.random() * 900000); // 6 digits
    return `EMP-${randomNum}`;
};
export const getHrAccessSummary = (canEditHrRecords, canProvisionStaffAccounts, canUpdateStaffAccounts) => {
    if (!canEditHrRecords) return { tone: 'border-stone-200 bg-stone-50 text-stone-600', label: 'View only access' };
    if (canProvisionStaffAccounts) return { tone: 'border-emerald-200 bg-emerald-50 text-emerald-700', label: 'Editable people access' };
    if (canUpdateStaffAccounts) return { tone: 'border-amber-200 bg-amber-50 text-amber-700', label: 'Editable people access' };
    return { tone: 'border-stone-200 bg-stone-50 text-stone-600', label: 'Records only' };
};
export function getWorkshopPayrollFormData(sellerOwner) {
    return {
        overtime_rate: sellerOwner.overtime_rate ?? 50.00,
        overtime_multiplier: sellerOwner.overtime_multiplier || 1.25,
        payroll_factor_method: sellerOwner.payroll_factor_method || 'custom',
        enable_statutory_deductions: sellerOwner.enable_statutory_deductions ?? false,
        rest_day_ot_multiplier: sellerOwner.rest_day_ot_multiplier || 1.69,
        holiday_ot_multiplier: sellerOwner.holiday_ot_multiplier || 2.60,
        payroll_working_days: sellerOwner.payroll_working_days || 22,
        standard_workday_hours: sellerOwner.standard_workday_hours || 8.0,
        shift_start_time: sellerOwner.shift_start_time || '08:00',
        shift_end_time: sellerOwner.shift_end_time || '17:00',
        shift_schedule_mode: sellerOwner.shift_schedule_mode || 'uniform',
        daily_shifts: sellerOwner.daily_shifts || null,
        grace_period_minutes: sellerOwner.grace_period_minutes ?? 15,
        earliest_clock_in_minutes: sellerOwner.earliest_clock_in_minutes ?? 30,
        enforce_strict_shift_window: sellerOwner.enforce_strict_shift_window ?? true,
        break_window_start: sellerOwner.break_window_start || '11:30',
        break_window_end: sellerOwner.break_window_end || '13:30',
        break_allowance_minutes: sellerOwner.break_allowance_minutes ?? 60,
    };
}