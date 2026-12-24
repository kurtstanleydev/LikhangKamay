<?php
declare(strict_types=1);
namespace App\Http\Requests\Consumer;
use Illuminate\Foundation\Http\FormRequest;
class StoreReviewRequest extends FormRequest {
    public function authorize(): bool { return true; }
    public function rules(): array {
        return [
            'product_id' => ['required', 'exists:products,id'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:1000'],
            'photos.*' => ['nullable', 'image', 'max:4096'],
        ];
    }
}
