<?php
declare(strict_types=1);
namespace App\Http\Requests\Seller\HR;
use App\Support\HRWorkflowHelper;
use Illuminate\Foundation\Http\FormRequest;
class RejectAttendanceSessionRequest extends FormRequest {
    public function authorize(): bool {
        $actor = $this->user();
        return $actor !== null && HRWorkflowHelper::canEditHrRecords($actor);
    }
    public function rules(): array { return ['reason' => 'nullable|string|max:255']; }
}
