<?php
declare(strict_types=1);
namespace App\Http\Requests\Admin;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
class MarkArtisanDocumentViewedRequest extends FormRequest {
    public function authorize(): bool { return Gate::allows('admin-action'); }
    public function rules(): array { return ['document' => 'required|string|in:business_permit,dti_registration,valid_id,tin_id']; }
}
