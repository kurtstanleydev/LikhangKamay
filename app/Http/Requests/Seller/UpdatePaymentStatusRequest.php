<?php
declare(strict_types=1);
namespace App\Http\Requests\Seller;
use Illuminate\Foundation\Http\FormRequest;
class UpdatePaymentStatusRequest extends FormRequest {
    public function authorize(): bool { return true; }
    public function rules(): array {
        return [
            'payment_status' => ['required', 'string', 'in:paid'],
        ];
    }
}
