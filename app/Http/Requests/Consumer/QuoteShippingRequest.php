<?php
declare(strict_types=1);
namespace App\Http\Requests\Consumer;
use Illuminate\Foundation\Http\FormRequest;
class QuoteShippingRequest extends FormRequest {
    public function authorize(): bool { return true; }
    public function rules(): array {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'shipping_method' => ['required', 'string', 'in:Delivery,Pick Up'],
            'selected_address_id' => ['nullable'],
            'shipping_address' => ['nullable', 'string'],
            'shipping_address_type' => ['nullable', 'string', 'in:home,office,other'],
            'shipping_street_address' => ['nullable', 'string', 'max:255'],
            'shipping_barangay' => ['nullable', 'string', 'max:255'],
            'shipping_city' => ['nullable', 'string', 'max:255'],
            'shipping_region' => ['nullable', 'string', 'max:255'],
            'shipping_postal_code' => ['nullable', 'string', 'max:20'],
        ];
    }
    public function messages(): array { return ['items.required' => 'Your cart is empty. Please add items to proceed.', 'items.min' => 'Your cart is empty. Please add items to proceed.']; }
}
