<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\Category;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\RecipeVersion;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrderFlowTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::create([
            'name' => ucfirst($role),
            'email' => $role.'@test.local',
            'password' => 'password',
            'role' => $role,
            'status' => 'active',
        ]);
    }

    private function plainProduct(): Product
    {
        $category = Category::firstOrCreate(['name' => 'Ice Cream']);

        return Product::create([
            'category_id' => $category->id,
            'name' => 'Es Cone',
            'base_price' => 5000,
            'status' => 'active',
        ]);
    }

    private function placeOrder(User $admin, ?Product $product = null, array $override = []): Order
    {
        $product ??= $this->plainProduct();

        $payload = array_merge([
            'request_key' => (string) Str::uuid(),
            'order_type' => 'dine_in',
            'payment_method' => 'cash',
            'cash_received' => 50000,
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'modifier_ids' => []]],
        ], $override);

        $this->actingAs($admin)->postJson(route('pos.checkout'), $payload)->assertCreated();

        return Order::latest('id')->firstOrFail();
    }

    private function advance(User $admin, Order $order): void
    {
        $this->actingAs($admin)
            ->post(route('pos.orders.advance', $order), ['from' => $order->fresh()->order_status])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
    }

    public function test_walk_in_order_moves_through_its_flow_and_completed_is_final(): void
    {
        $admin = $this->user('admin');
        $order = $this->placeOrder($admin);

        foreach (['preparing', 'ready', 'completed'] as $expected) {
            $this->advance($admin, $order);
            $this->assertSame($expected, $order->fresh()->order_status);
        }

        $this->assertNotNull($order->fresh()->completed_at);

        $this->actingAs($admin)
            ->post(route('pos.orders.advance', $order), ['from' => 'completed'])
            ->assertSessionHasErrors('order');
    }

    public function test_a_stale_status_cannot_skip_a_step(): void
    {
        $admin = $this->user('admin');
        $order = $this->placeOrder($admin);

        $this->actingAs($admin)
            ->post(route('pos.orders.advance', $order), ['from' => 'ready'])
            ->assertSessionHasErrors('order');

        $this->assertSame('confirmed', $order->fresh()->order_status);
    }

    public function test_whatsapp_pickup_has_a_picked_up_step(): void
    {
        $admin = $this->user('admin');
        $order = $this->placeOrder($admin, null, [
            'order_type' => 'whatsapp_pickup',
            'customer' => ['name' => 'Budi', 'whatsapp' => '081234567890'],
        ]);

        foreach (['preparing', 'ready', 'picked_up', 'completed'] as $expected) {
            $this->advance($admin, $order);
            $this->assertSame($expected, $order->fresh()->order_status);
        }
    }

    public function test_whatsapp_pickup_requires_a_customer(): void
    {
        $admin = $this->user('admin');
        $product = $this->plainProduct();

        $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'request_key' => (string) Str::uuid(),
            'order_type' => 'whatsapp_pickup',
            'payment_method' => 'cash',
            'cash_received' => 50000,
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'modifier_ids' => []]],
        ])->assertUnprocessable();

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_unpaid_qris_order_cannot_be_processed(): void
    {
        $admin = $this->user('admin');
        $order = $this->placeOrder($admin, null, ['payment_method' => 'qris', 'cash_received' => null]);

        $this->actingAs($admin)
            ->post(route('pos.orders.advance', $order), ['from' => 'confirmed'])
            ->assertSessionHasErrors('order');
    }

    public function test_cancellation_request_needs_a_reason_and_blocks_progress_while_pending(): void
    {
        $admin = $this->user('admin');
        $order = $this->placeOrder($admin);
        $url = route('pos.orders.cancel-request', $order);

        $this->actingAs($admin)->post($url, ['reason' => ''])->assertSessionHasErrors('reason');

        $this->actingAs($admin)
            ->post($url, ['reason' => 'Pelanggan membatalkan pesanan'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('approvals', [
            'type' => 'order_cancellation',
            'subject_id' => $order->id,
            'status' => 'pending',
        ]);

        // pengajuan dobel ditolak
        $this->actingAs($admin)
            ->post($url, ['reason' => 'Pelanggan membatalkan pesanan'])
            ->assertSessionHasErrors('order');
        $this->assertSame(1, Approval::count());

        // selama menunggu keputusan, status tidak boleh maju
        $this->actingAs($admin)
            ->post(route('pos.orders.advance', $order), ['from' => 'confirmed'])
            ->assertSessionHasErrors('order');
    }

    public function test_unpaid_qris_order_is_cancelled_directly_not_via_approval(): void
    {
        $admin = $this->user('admin');
        $order = $this->placeOrder($admin, null, ['payment_method' => 'qris', 'cash_received' => null]);

        $this->actingAs($admin)
            ->post(route('pos.orders.cancel-request', $order), ['reason' => 'Pelanggan tidak jadi'])
            ->assertSessionHasErrors('order');

        $this->assertSame(0, Approval::count());
    }

    public function test_owner_approval_cancels_the_order_and_restocks_once(): void
    {
        [$admin, $owner, $product] = $this->stockedWorld();
        $order = $this->placeOrder($admin, $product); // 1 porsi = 80 ml

        $batch = InventoryBatch::firstOrFail();
        $this->assertSame(320, $batch->active_qty);

        $this->actingAs($admin)
            ->post(route('pos.orders.cancel-request', $order), ['reason' => 'Pelanggan membatalkan pesanan'])
            ->assertSessionHasNoErrors();

        $approval = Approval::firstOrFail();
        $decide = route('owner.approvals.decide', $approval);

        $this->actingAs($owner)
            ->post($decide, ['decision' => 'approve', 'restock' => 1, 'note' => 'Belum dibuat'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('cancelled', $order->fresh()->order_status);
        $this->assertSame(400, $batch->fresh()->active_qty);
        $this->assertDatabaseHas('stock_reservations', ['order_id' => $order->id, 'status' => 'reversed']);
        $this->assertDatabaseHas('stock_movements', ['type' => 'adjustment', 'quantity' => 80]);
        $this->assertSame('approved', $approval->fresh()->status);
        $this->assertSame($owner->id, $approval->fresh()->decided_by);

        // keputusan kedua tidak mengubah apa pun (stok tidak bertambah dua kali)
        $this->actingAs($owner)->post($decide, ['decision' => 'approve', 'restock' => 1])->assertRedirect();
        $this->assertSame(400, $batch->fresh()->active_qty);
    }

    public function test_approving_without_restock_keeps_the_ingredients_consumed(): void
    {
        [$admin, $owner, $product] = $this->stockedWorld();
        $order = $this->placeOrder($admin, $product);

        $this->actingAs($admin)
            ->post(route('pos.orders.cancel-request', $order), ['reason' => 'Sudah terlanjur dibuat'])
            ->assertSessionHasNoErrors();

        $this->actingAs($owner)
            ->post(route('owner.approvals.decide', Approval::firstOrFail()), ['decision' => 'approve'])
            ->assertRedirect();

        $this->assertSame('cancelled', $order->fresh()->order_status);
        $this->assertSame(320, InventoryBatch::firstOrFail()->active_qty);
    }

    public function test_rejection_needs_a_note_and_lets_the_order_continue(): void
    {
        $admin = $this->user('admin');
        $owner = $this->user('owner');
        $order = $this->placeOrder($admin);

        $this->actingAs($admin)
            ->post(route('pos.orders.cancel-request', $order), ['reason' => 'Pelanggan membatalkan pesanan'])
            ->assertSessionHasNoErrors();

        $decide = route('owner.approvals.decide', Approval::firstOrFail());

        $this->actingAs($owner)->post($decide, ['decision' => 'reject'])->assertSessionHasErrors('note');

        $this->actingAs($owner)
            ->post($decide, ['decision' => 'reject', 'note' => 'Pesanan sudah jadi'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('rejected', Approval::firstOrFail()->status);
        $this->assertSame('confirmed', $order->fresh()->order_status);

        $this->advance($admin, $order);
        $this->assertSame('preparing', $order->fresh()->order_status);
    }

    public function test_admin_cannot_decide_approvals(): void
    {
        $admin = $this->user('admin');
        $order = $this->placeOrder($admin);

        $this->actingAs($admin)
            ->post(route('pos.orders.cancel-request', $order), ['reason' => 'Pelanggan membatalkan pesanan']);

        $this->actingAs($admin)
            ->post(route('owner.approvals.decide', Approval::firstOrFail()), ['decision' => 'approve'])
            ->assertForbidden();
    }

    /** @return array{0: User, 1: User, 2: Product} produk dengan resep 80 ml dan 400 ml stok Active */
    private function stockedWorld(): array
    {
        $admin = $this->user('admin');
        $owner = $this->user('owner');
        $product = $this->plainProduct();

        $item = InventoryItem::create([
            'name' => 'Es Krim', 'category' => 'raw_material', 'base_unit' => 'ml', 'min_stock' => 0,
        ]);

        $version = RecipeVersion::create([
            'product_id' => $product->id, 'version_no' => 1, 'is_current' => true,
            'verified_by' => $owner->id, 'verified_at' => now(),
        ]);
        $version->components()->create(['inventory_item_id' => $item->id, 'quantity' => 80]);

        $stock = app(StockService::class);
        $stock->receive($admin, $item, 1000, 20000);
        $stock->transfer($admin, $item, 400);

        return [$admin, $owner, $product];
    }
}