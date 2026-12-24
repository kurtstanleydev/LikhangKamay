<?php
declare(strict_types=1);
namespace App\Http\Requests\Admin;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
class RejectArtisanRequest extends FormRequest {
    public function authorize(): bool { return Gate::allows('admin-action'); }
    public function rules(): array {
        return [
            'reason' => ['nullable', 'string', 'max:1000'],
            'revision_items' => ['nullable', 'array', 'max:20'],
            'revision_items.*.key' => ['required_with:revision_items', 'string', 'max:80'],
            'revision_items.*.label' => ['nullable', 'string', 'max:120'],
            'revision_items.*.note' => ['nullable', 'string', 'max:500'],
        ];
    }
    public function withValidator($validator): void {
        $validator->after(function ($validator) {
            $reason = trim((string) $this->input('reason', ''));
            $items = $this->input('revision_items', []);
            if (empty($items) && mb_strlen($reason) < 10) { $validator->errors()->add('reason', 'Select at least one revision item or enter at least 10 characters of feedback.'); }
        });
    }
}
