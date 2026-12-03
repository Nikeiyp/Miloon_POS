<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

        private function admin(): User
    {
        return User::create([
            'name' => 'Ara',
            'email' => 'ara@test.local',
            'password' => 'password',
            'role' => 'admin',
            'status' => 'active',
        ]);
    }

    private function product(int $price = 10000, string $status = 'active'): Product
    {
        $category = Category::create(['name' => 'Ice Cream']);

        return Product::create([
            'category_id' => $category->id, 'name' => 'Es Cone', 'base_price' => $price, 'status' => $status,
        ]);
    }

    private function payload(Product $product, array $override = []): array
    {
        return array_merge([
            'request_key' => (string) Str::uuid(),
            'order_type' => 'dine_in',
            'payment_method' => 'cash',
            'cash_received' => 50000,
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'modifier_ids' => []]],
        ], $override);
    }

    public function test_cash_checkout_creates_paid_order_with_change(): void
    {
        $product = $this->product();

        $this->actingAs($this->admin())
            ->postJson(route('pos.checkout'), $this->payload($product))
            ->assertCreated()
            ->assertJsonPath('order.total', 20000)
            ->assertJsonPath('order.change', 30000)
            ->assertJsonPath('order.payment_status', 'paid');

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_same_request_key_never_creates_a_duplicate_order(): void
    {
        $admin = $this->admin();
        $payload = $this->payload($this->product());

        $first = $this->actingAs($admin)->postJson(route('pos.checkout'), $payload)->assertCreated();
        $second = $this->actingAs($admin)->postJson(route('pos.checkout'), $payload)
            ->assertOk()
            ->assertJsonPath('duplicate', true);

        $this->assertSame($first->json('order.number'), $second->json('order.number'));
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('transaction_requests', 1);
    }

    public function test_same_key_with_different_payload_is_rejected(): void
    {
        $admin = $this->admin();
        $payload = $this->payload($this->product());

        $this->actingAs($admin)->postJson(route('pos.checkout'), $payload)->assertCreated();

        $changed = $payload;
        $changed['items'][0]['quantity'] = 3;

        $this->actingAs($admin)->postJson(route('pos.checkout'), $changed)->assertStatus(409);
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_insufficient_cash_saves_nothing(): void
    {
        $payload = $this->payload($this->product(), ['cash_received' => 5000]);

        $this->actingAs($this->admin())
            ->postJson(route('pos.checkout'), $payload)
            ->assertUnprocessable();

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('transaction_requests', 0); // registry ikut dibatalkan
    }

    public function test_unavailable_product_cannot_be_sold(): void
    {
        $product = $this->product(10000, 'unavailable');

        $this->actingAs($this->admin())
            ->postJson(route('pos.checkout'), $this->payload($product))
            ->assertUnprocessable();

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_order_numbers_are_sequential_per_day(): void
    {
        $admin = $this->admin();
        $product = $this->product();

        $a = $this->actingAs($admin)->postJson(route('pos.checkout'), $this->payload($product))->json('order.number');
        $b = $this->actingAs($admin)->postJson(route('pos.checkout'), $this->payload($product))->json('order.number');

        $this->assertStringEndsWith('-0001', $a);
        $this->assertStringEndsWith('-0002', $b);
    }

    public function test_qris_is_pending_until_confirmed_and_confirm_is_idempotent(): void
    {
        $admin = $this->admin();
        $payload = $this->payload($this->product(), ['payment_method' => 'qris', 'cash_received' => null]);

        $this->actingAs($admin)->postJson(route('pos.checkout'), $payload)
            ->assertCreated()
            ->assertJsonPath('order.payment_status', 'pending');

        $order = Order::firstOrFail();

        $this->actingAs($admin)->post(route('pos.orders.confirm-qris', $order))->assertRedirect();
        $this->actingAs($admin)->post(route('pos.orders.confirm-qris', $order))->assertRedirect();

        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'payment.qris_confirmed')->count());
    }
}