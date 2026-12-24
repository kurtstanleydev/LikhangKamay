<?php
declare(strict_types=1);
namespace App\Http\Requests\Admin;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
class DisciplineUserRequest extends FormRequest {
    public function authorize(): bool { return Gate::allows('admin-action'); }
    public function rules(): array {
        return ['action' => 'required|string|in:warning,suspension,ban,lift_suspension,unban', 'reason' => 'required|string|max:1000', 'duration_days' => 'required_if:action,suspension|nullable|integer|in:3,7,14,30'];
    }
}
