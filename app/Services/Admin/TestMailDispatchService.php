<?php

namespace App\Services\Admin;

use App\Mail\ArtisanApplicationReceivedMail;
use App\Mail\BuyerOrderConfirmationMail;
use App\Mail\PaymentReceiptMail;
use App\Mail\StaffWelcomeInviteMail;
use App\Mail\SubscriptionBillingReceiptMail;
use App\Models\Order;
use App\Models\Product;
use App\Models\SponsorshipRequest;
use App\Models\User;
use App\Notifications\ProductModerationNotification;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\SponsorshipStatusNotification;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

class TestMailDispatchService
{
    public const SUPPORTED_TEMPLATES = [
        'verify_email',
        'reset_password',
        'order_receipt',
        'product_moderation',
        'sponsorship_status',
        'dispute_update',
        'low_stock',
        'buyer_order_confirmation',
        'artisan_application_received',
        'payment_receipt',
        'subscription_billing_receipt',
        'staff_welcome_invite',
    ];

    /**
     * Dispatch a sample transactional email for the given template and return its display label.
     */
    public function dispatch(string $email, string $template): string
    {
        return match ($template) {
            'buyer_order_confirmation' => $this->sendBuyerOrderConfirmation($email),
            'artisan_application_received' => $this->sendArtisanApplicationReceived($email),
            'payment_receipt' => $this->sendPaymentReceipt($email),
            'subscription_billing_receipt' => $this->sendSubscriptionBillingReceipt($email),
            'staff_welcome_invite' => $this->sendStaffWelcomeInvite($email),
            'verify_email' => $this->sendVerifyEmail($email),
            'reset_password' => $this->sendResetPassword($email),
            'order_receipt' => $this->sendRawTemplate(
                $email,
                'Order Confirmation & Receipt #ORD-SAMPLE-1001 - LikhangKamay',
                "Hello,\n\nThis is a sample order confirmation receipt for Order #ORD-SAMPLE-1001.\n\nItems:\n- Handcrafted Ceramic Vase x 1 (₱1,250.00)\n\nTotal Paid: ₱1,250.00\nPayment Method: PayMongo E-Wallet (GCash)\n\nThank you for supporting Filipino artisans on LikhangKamay!",
                'Order Receipt & Confirmation'
            ),
            'product_moderation' => $this->sendProductModeration($email),
            'sponsorship_status' => $this->sendSponsorshipStatus($email),
            'dispute_update' => $this->sendRawTemplate(
                $email,
                'Dispute Resolution Status Update - LikhangKamay',
                "Hello,\n\nAn update has been posted on your escalated dispute for Order #ORD-SAMPLE-1001.\n\nResolution Status: RESOLVED IN FAVOR OF BUYER\nResolution Note: Full refund authorized following inspection.\n\nLog into LikhangKamay to view the full resolution summary.",
                'Dispute Update Alert'
            ),
            'low_stock' => $this->sendRawTemplate(
                $email,
                'Low Stock Warning: Handcrafted Ceramic Vase - LikhangKamay',
                "WARNING: Low Stock Alert for LikhangKamay Artisan Inventory\n\nProduct: Handcrafted Ceramic Vase (SKU: LK-SAMPLE-101)\nRemaining Units: 2\n\nPlease restock this item soon to avoid automated catalog unlisting.",
                'Low Stock Warning'
            ),
            default => throw new InvalidArgumentException('Invalid template specified.'),
        };
    }

    private function sendBuyerOrderConfirmation(string $email): string
    {
        $sampleOrder = Order::with(['items', 'artisan'])->first() ?? new Order([
            'id' => 99999,
            'order_number' => 'LK-SAMPLE-1001',
            'customer_name' => 'Maria Clara',
            'total_amount' => 1250.00,
            'payment_method' => 'GCash',
            'payment_status' => 'paid',
        ]);
        Mail::to($email)->send(new BuyerOrderConfirmationMail($sampleOrder));

        return 'Buyer Order Confirmation & Receipt';
    }

    private function sendArtisanApplicationReceived(string $email): string
    {
        $sampleArtisan = User::where('role', 'artisan')->first() ?? new User([
            'id' => 99999,
            'name' => 'Maria Clara',
            'email' => $email,
            'shop_name' => 'Sampaguita Crafts Studio',
        ]);
        Mail::to($email)->send(new ArtisanApplicationReceivedMail($sampleArtisan));

        return 'Artisan Application Received Acknowledgment';
    }

    private function sendPaymentReceipt(string $email): string
    {
        $sampleOrder = Order::with(['items', 'artisan'])->first() ?? new Order([
            'id' => 99999,
            'order_number' => 'LK-SAMPLE-1001',
            'customer_name' => 'Maria Clara',
            'total_amount' => 1250.00,
            'payment_id' => 'pay_sample_test_12345',
            'payment_method' => 'GCash (PayMongo)',
            'payment_status' => 'paid',
        ]);
        Mail::to($email)->send(new PaymentReceiptMail($sampleOrder));

        return 'Online Payment Receipt';
    }

    private function sendSubscriptionBillingReceipt(string $email): string
    {
        $sampleArtisan = User::where('role', 'artisan')->first() ?? new User([
            'id' => 99999,
            'name' => 'Maria Clara',
            'email' => $email,
            'shop_name' => 'Sampaguita Crafts Studio',
            'premium_tier' => 'premium',
        ]);
        Mail::to($email)->send(new SubscriptionBillingReceiptMail($sampleArtisan, null, 'Premium', 499.00));

        return 'Subscription Billing Receipt';
    }

    private function sendStaffWelcomeInvite(string $email): string
    {
        $sampleStaff = new User([
            'id' => 99999,
            'name' => 'Juan Dela Cruz',
            'email' => $email,
            'role' => 'staff',
        ]);
        Mail::to($email)->send(new StaffWelcomeInviteMail($sampleStaff, null, 'Sampaguita Crafts Studio', 'TempPass@2026'));

        return 'Staff Account Welcome & Credentials Invite';
    }

    private function sendVerifyEmail(string $email): string
    {
        Notification::route('mail', $email)->notify(
            new VerifyEmailNotification('849204', now()->addMinutes(15))
        );

        return 'Email Verification Code';
    }

    private function sendResetPassword(string $email): string
    {
        $notifiable = new class($email) {
            public function __construct(public string $email) {}

            public function getEmailForPasswordReset(): string
            {
                return $this->email;
            }

            public function getKey(): int
            {
                return 1;
            }
        };
        Notification::send([$notifiable], new ResetPasswordNotification('sample-reset-token-12345'));

        return 'Password Reset Link';
    }

    private function sendProductModeration(string $email): string
    {
        $sampleProduct = Product::first() ?? new Product([
            'name' => 'Handcrafted Ceramic Vase',
            'sku' => 'LK-SAMPLE-101',
            'price' => 1250.00,
        ]);
        Notification::route('mail', $email)->notify(
            new ProductModerationNotification($sampleProduct, 'approved', 'Your product complies with all platform artisan quality guidelines.')
        );

        return 'Product Moderation Notice';
    }

    private function sendSponsorshipStatus(string $email): string
    {
        $sampleSponsorship = SponsorshipRequest::with(['user', 'product'])->first() ?? new SponsorshipRequest([
            'id' => 999,
            'status' => 'approved',
            'package_type' => 'featured_artisan',
        ]);
        Notification::route('mail', $email)->notify(
            new SponsorshipStatusNotification($sampleSponsorship)
        );

        return 'Sponsorship Status Notice';
    }

    private function sendRawTemplate(string $email, string $subject, string $body, string $label): string
    {
        Mail::raw($body, function ($message) use ($email, $subject) {
            $message->to($email)->subject($subject);
        });

        return $label;
    }
}
