<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use App\Models\User;
use App\Models\Product;
use App\Models\Order;
use App\Models\OrderItem;
use App\Mail\OrderPlaced;
use App\Mail\OrderAccepted;
use App\Mail\OrderShipped;
use App\Mail\OrderDelivered;
use App\Mail\RefundProcessed;
use App\Mail\ReturnRequested;
use App\Mail\ShipmentReminder;
use App\Mail\NewArtisanApplication;
use App\Mail\ArtisanApproved;
use App\Mail\ArtisanRejected;
use App\Mail\SponsorshipStatusUpdated;
use App\Mail\ProductModerationResult;
use App\Mail\LowStockAlert;
use App\Mail\OrderCancelled;
use App\Mail\ReturnRequestRejected;
use App\Mail\DisputeArbitratedSellerWins;
use App\Mail\DisputeEscalated;
class SendTestEmails extends Command {
    protected $signature = 'emails:send-test';
    protected $description = 'Send test emails to Seller, Buyer, and Admin for verification';
    public function handle() {
        $sellerEmail = 'kurtapexlegends@gmail.com';
        $buyerEmail = 'kurtstanleytalastas@gmail.com';
        $adminEmail = 'likhangkamaybusiness@gmail.com';
        $this->info("Fetching or creating test data...");
        $seller = User::where('role', 'artisan')->first();
        if (!$seller) {
            $this->info("No artisan seller found. Creating one...");
            $seller = User::create([
                'name' => 'Kurts Apex Legends Seller',
                'first_name' => 'Kurts',
                'last_name' => 'Legends',
                'email' => $sellerEmail,
                'password' => bcrypt('password'),
                'role' => 'artisan',
                'shop_name' => 'Apex Legends Pottery Shop',
                'shop_slug' => 'apex-legends-pottery',
                'artisan_status' => 'approved',
                'setup_completed_at' => now(),
                'approved_at' => now(),
            ]);
        }
        $buyer = User::where('role', 'buyer')->first();
        if (!$buyer) {
            $this->info("No buyer found. Creating one...");
            $buyer = User::create(['name' => 'Kurt Stanley Talastas', 'first_name' => 'Kurt', 'last_name' => 'Talastas', 'email' => $buyerEmail, 'password' => bcrypt('password'), 'role' => 'buyer']);
        }
        $product = Product::first();
        if (!$product) {
            $this->info("No product found. Creating one...");
            $product = Product::create([
                'user_id' => $seller->id,
                'sku' => 'TEST-PROD-001',
                'name' => 'Handcrafted Clay Mug',
                'description' => 'A beautifully glazed clay mug made by local artisans.',
                'category' => 'Mugs',
                'status' => 'Active',
                'price' => 250.00,
                'cost_price' => 120.00,
                'stock' => 10,
                'sold' => 0,
                'lead_time' => 3,
                'cover_photo_path' => 'products/clay-mug.jpg',
            ]);
        }
        $order = Order::with('items')->latest()->first();
        if (!$order) {
            $this->info("No orders found. Creating one...");
            $financeService = new \App\Services\OrderFinanceService();
            $finance = $financeService->calculateAmounts(250.00, 'Delivery', 10.00);
            $order = Order::create([
                'artisan_id' => $seller->id,
                'user_id' => $buyer->id,
                'order_number' => 'ORD-TEST-1001',
                'customer_name' => $buyer->name,
                'merchandise_subtotal' => $finance['merchandise_subtotal'],
                'convenience_fee_amount' => $finance['convenience_fee_amount'],
                'shipping_fee_amount' => $finance['shipping_fee_amount'],
                'platform_commission_amount' => $finance['platform_commission_amount'],
                'seller_net_amount' => $finance['seller_net_amount'],
                'total_amount' => $finance['total_amount'],
                'status' => 'Accepted',
                'payment_method' => 'COD',
                'payment_status' => 'pending',
                'received_at' => null,
                'warranty_expires_at' => null,
                'shipping_address' => '456 Maginhawa St, Quezon City, Metro Manila',
                'shipping_method' => 'Delivery',
                'shipping_notes' => 'Please leave it at the gate if I am not home.',
            ]);
            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'product_name' => $product->name,
                'price' => $product->price,
                'cost' => $product->cost_price,
                'quantity' => 1,
                'product_img' => $product->cover_photo_path,
            ]);
            $order->load('items');
        }
        $this->info("Sending emails with 1-second delay between each to avoid Resend API rate limits...");
        $this->info("Sending to Seller: $sellerEmail");
        Mail::to($sellerEmail)->send(new OrderPlaced($order));
        sleep(1);
        Mail::to($sellerEmail)->send(new ReturnRequested($order));
        sleep(1);
        Mail::to($sellerEmail)->send(new ShipmentReminder($order));
        sleep(1);
        $sponsorship = new \App\Models\SponsorshipRequest(['status' => 'rejected', 'rejection_reason' => 'Product images do not meet the quality guidelines.']);
        $sponsorship->setRelation('product', $product);
        Mail::to($sellerEmail)->send(new SponsorshipStatusUpdated($sponsorship));
        sleep(1);
        Mail::to($sellerEmail)->send(new ProductModerationResult($product, 'rejected', 'Listing contains copyrighted brand names.'));
        sleep(1);
        Mail::to($sellerEmail)->send(new LowStockAlert($product));
        sleep(1);
        $this->info("Sending to Buyer: $buyerEmail");
        Mail::to($buyerEmail)->send(new OrderAccepted($order));
        sleep(1);
        Mail::to($buyerEmail)->send(new OrderShipped($order));
        sleep(1);
        Mail::to($buyerEmail)->send(new OrderDelivered($order));
        sleep(1);
        Mail::to($buyerEmail)->send(new RefundProcessed($order));
        sleep(1);
        Mail::to($buyerEmail)->send(new OrderCancelled($order, 'Cancelled by customer.'));
        sleep(1);
        Mail::to($buyerEmail)->send(new ReturnRequestRejected($order, 'Product has been used and damaged by the buyer.'));
        sleep(1);
        Mail::to($buyerEmail)->send(new DisputeArbitratedSellerWins($order, 'Buyer failed to return the product within the 7-day window.'));
        sleep(1);
        $this->info("Sending to Super Admin: $adminEmail");
        Mail::to($adminEmail)->send(new NewArtisanApplication($seller));
        sleep(1);
        Mail::to($sellerEmail)->send(new ArtisanApproved($seller));
        sleep(1);
        Mail::to($sellerEmail)->send(new ArtisanRejected($seller));
        sleep(1);
        Mail::to($adminEmail)->send(new DisputeEscalated($order, 'Seller rejected the refund claiming the product was modified.'));
        $this->info("All test emails sent successfully!");
        return 0;
    }
}
