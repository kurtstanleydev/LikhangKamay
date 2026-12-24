<?php
namespace App\Http\Requests\Consumer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
class ValidateVoucherRequest extends FormRequest {
    public function authorize(): bool { return $this->user() !== null; }
    public function rules(): array {
        $activeProductRule = Rule::exists('products', 'id')->whereNull('deleted_at');
        return [
            'code' => 'required|string|max:50',
            'shop_id' => 'nullable|integer',
            'subtotals' => 'required|array|min:1',
            'subtotals.*' => 'required|numeric|min:0',
            'items' => 'nullable|array',
            'items.*.id' => ['nullable', 'integer', 'min:1', $activeProductRule],
            'items.*.product_id' => ['nullable', 'integer', 'min:1', $activeProductRule],
            'items.*.qty' => 'nullable|integer|min:1|max:10000',
        ];
    }
}
