<?php
declare(strict_types=1);
namespace App\Http\Requests\Seller;
use Illuminate\Foundation\Http\FormRequest;
class ApproveReturnRequest extends FormRequest {
    public function authorize(): bool { return true; }
    public function rules(): array {
        return [
            'action_type' => ['required', 'in:refund,replace'],
            'replacement_resolution_description' => ['required_if:action_type,replace', 'string', 'max:2000'],
        ];
    }
}
