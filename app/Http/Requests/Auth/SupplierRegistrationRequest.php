<?php
declare(strict_types=1);
namespace App\Http\Requests\Auth;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
class SupplierRegistrationRequest extends FormRequest {
    public function authorize(): bool { return true; }
    public function rules(): array {
        return [
            'first_name' => ['required', 'string', 'min:2', 'max:50'],
            'last_name' => ['nullable', 'string', 'max:50'],
            'company_name' => ['required', 'string', 'min:3', 'max:100', Rule::unique('users', 'shop_name')],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', Password::defaults()],
            'terms' => ['accepted'],
        ];
    }
    public function messages(): array {
        return ['company_name.unique' => 'A business or supplier shop with this name is already registered.', 'terms.accepted' => 'You must agree to the LikhangKamay Supplier & Wholesale Terms of Service.'];
    }
}
