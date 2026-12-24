<?php
declare(strict_types=1);
namespace App\Http\Requests\Admin;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
class BulkApproveArtisansRequest extends FormRequest {
    public function authorize(): bool { return Gate::allows('admin-action'); }
    public function rules(): array { return ['ids' => 'required|array', 'ids.*' => 'exists:users,id']; }
}
