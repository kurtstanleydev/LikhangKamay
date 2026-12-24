<?php
declare(strict_types=1);
namespace App\Http\Requests\Seller;
use Illuminate\Foundation\Http\FormRequest;
class UpdateWholesaleOrderStatusRequest extends FormRequest {
    public function authorize(): bool {
        $user = $this->user()?->getEffectiveSeller() ?? $this->user();
        return (bool) ($user && ($user->isArtisan() || $user->isStaff()));
    }
    public function rules(): array {
        return [
            'status' => ['required', 'string', 'in:Accepted,Processing,Rejected,Shipped,Ready for Pickup,Delivered,Completed,Cancelled'],
            'tracking_number' => ['nullable', 'string', 'max:100'],
            'shipping_notes' => ['nullable', 'string', 'max:500'],
            'proof_of_delivery' => ['nullable', 'image', 'max:4096'],
        ];
    }
}
