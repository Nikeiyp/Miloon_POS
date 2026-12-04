<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\Modifier;
use App\Models\ModifierComponent;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\RecipeVersion;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class StockCheckoutTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Produk "Es Cone": resep 80 ml Es Krim per porsi.
     * Stok seed: 1 batch 1000 ml (Rp20.000 -> Rp20/ml), sebagian dipindah ke Active.
     *
     * @return array{0: User, 1: User, 2: Product, 3: InventoryItem}
     */
    private function setup_world(int $activeMl = 400, bool $seed = true): array
    {
        $admin = User::create([
            'name' => 'Ara', 'email' => 'ara@test.local', 'password' => 'password',
            'role' => 'admin', 'status' => 'active',
        ]);
        $owner = User::create([
            'name' => 'Owner', 'email' => 'owner@test.local', 'password' => 'password',
            'role' => 'owner', 'status' => 'active',
        ]);

        $category = Category::create(['name' => 'Ice Cream']);
        $product = Product::create([
            'category_id' => $category->id, 'name' => 'Es Cone', 'base_price' => 5000, 'status' => 'active',
        ]);
        $item = InventoryItem::create([
            'name' => 'Es Krim', 'category' => 'raw_material', 'base_unit' => 'ml', 'min_stock' => 0,
        ]);

        $version = RecipeVersion::create([
            'product_id' => $product->id, 'version_no' => 1, 'is_current' => true,
            'verified_by' => $owner->id, 'verified_at' => now(),
        ]);
        $version->components()->create(['inventory_item_id' => $item->id, 'quantity' => 80]);

        if ($seed) {
            $stock = app(StockService::class);
            $stock->receive($admin, $item, 1000, 20000);

            if ($activeMl > 0) {
                $stock->transfer($admin, $item, $activeMl);
            }
        }

        return [$admin, $owner, $product, $item];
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

    public function test_cash_checkout_consumes_stock_and_snapshots_hpp(): void
    {
        [$admin, , $product] = $this->setup_world();

        $this->actingAs($admin)->postJson(route('pos.checkout'), $this->payload($product))->assertCreated();

        $batch = InventoryBatch::firstOrFail();
        $line = OrderItem::firstOrFail();

        $this->assertSame(240, $batch->active_qty); // 400 - 2 x 80
        $this->assertSame(0, $batch->held_qty);
        $this->assertSame(3200, $line->hpp_snapshot); // 160 ml x Rp20
        $this->assertNotNull($line->recipe_version_id);

        $this->assertDatabaseHas('stock_reservations', ['status' => 'consumed', 'quantity' => 160]);
        $this->assertDatabaseHas('stock_movements', [
            'type' => 'consume',
            'quantity' => 160,
            'source_type' => 'order_item',
            'source_id' => $line->id,
        ]);
    }

    public function test_consumption_follows_fifo_across_batches_and_costs_each_batch(): void
    {
        [$admin, , $product, $item] = $this->setup_world(0, false);
        $stock = app(StockService::class);

        $old = $stock->receive($admin, $item, 100, 1000);   // Rp10/ml
        $new = $stock->receive($admin, $item, 1000, 20000); // Rp20/ml
        $stock->transfer($admin, $item, 500);               // old: 100 aktif, new: 400 aktif

        $this->actingAs($admin)->postJson(route('pos.checkout'), $this->payload($product))->assertCreated();

        // 160 ml = 100 ml dari batch lama (Rp1.000) + 60 ml dari batch baru (Rp1.200)
        $this->assertSame(0, $old->fresh()->active_qty);
        $this->assertSame(340, $new->fresh()->active_qty);
        $this->assertSame(2200, OrderItem::firstOrFail()->hpp_snapshot);
    }

    public function test_insufficient_stock_blocks_the_order_and_saves_nothing(): void
    {
        [$admin, , $product] = $this->setup_world(100); // butuh 160, hanya 100

        $this->actingAs($admin)->postJson(route('pos.checkout'), $this->payload($product))->assertUnprocessable();

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('stock_reservations', 0);
        $this->assertDatabaseCount('transaction_requests', 0);
        $this->assertSame(0, InventoryBatch::firstOrFail()->held_qty);
    }

    public function test_second_order_cannot_oversell_the_remaining_stock(): void
    {
        [$admin, , $product] = $this->setup_world(200);

        $this->actingAs($admin)->postJson(route('pos.checkout'), $this->payload($product))->assertCreated(); // 160

        $one = ['items' => [['product_id' => $product->id, 'quantity' => 1, 'modifier_ids' => []]]];

        // sisa 40 ml, butuh 80 ml
        $this->actingAs($admin)->postJson(route('pos.checkout'), $this->payload($product, $one))->assertUnprocessable();

        $this->assertDatabaseCount('orders', 1);
    }

    public function test_qris_holds_stock_until_paid_then_consumes_it(): void
    {
        [$admin, , $product] = $this->setup_world();
        $qris = ['payment_method' => 'qris', 'cash_received' => null];

        $this->actingAs($admin)->postJson(route('pos.checkout'), $this->payload($product, $qris))->assertCreated();

        $batch = InventoryBatch::firstOrFail();
        $this->assertSame([400, 160], [$batch->active_qty, $batch->held_qty]);
        $this->assertSame(3, app(StockService::class)->productCapacity([$product->id])[$product->id]); // (400-160)/80

        $order = Order::firstOrFail();
        $this->actingAs($admin)->post(route('pos.orders.confirm-qris', $order))->assertRedirect();
        $this->actingAs($admin)->post(route('pos.orders.confirm-qris', $order))->assertRedirect(); // idempotent

        $batch = $batch->fresh();
        $this->assertSame([240, 0], [$batch->active_qty, $batch->held_qty]);
        $this->assertSame(1, DB::table('stock_movements')->where('type', 'consume')->count());
    }

    public function test_cancelling_a_pending_qris_order_releases_the_held_stock(): void
    {
        [$admin, , $product] = $this->setup_world();
        $qris = ['payment_method' => 'qris', 'cash_received' => null];

        $this->actingAs($admin)->postJson(route('pos.checkout'), $this->payload($product, $qris))->assertCreated();
        $order = Order::firstOrFail();

        $this->actingAs($admin)->post(route('pos.orders.cancel', $order))->assertRedirect();
        $this->actingAs($admin)->post(route('pos.orders.cancel', $order))->assertRedirect(); // idempotent

        $batch = InventoryBatch::firstOrFail();
        $this->assertSame([400, 0], [$batch->active_qty, $batch->held_qty]);
        $this->assertSame('cancelled', $order->fresh()->order_status);
        $this->assertSame(5, app(StockService::class)->productCapacity([$product->id])[$product->id]);

        // order yang sudah dibatalkan tidak bisa "dibayar" lagi
        $this->actingAs($admin)->post(route('pos.orders.confirm-qris', $order))->assertRedirect();

        $this->assertSame('failed', Payment::firstOrFail()->status);
        $this->assertSame(0, DB::table('stock_movements')->where('type', 'consume')->count());
    }

    public function test_modifier_ingredients_are_consumed_too(): void
    {
        [$admin, , $product] = $this->setup_world();
        $stock = app(StockService::class);

        $oreo = InventoryItem::create([
            'name' => 'Oreo', 'category' => 'raw_material', 'base_unit' => 'pcs', 'min_stock' => 0,
        ]);
        $stock->receive($admin, $oreo, 50, 50000);
        $stock->transfer($admin, $oreo, 50);

        $topping = Modifier::create(['name' => 'Topping Oreo', 'price_delta' => 2000]);
        ModifierComponent::create(['modifier_id' => $topping->id, 'inventory_item_id' => $oreo->id, 'quantity' => 2]);
        $product->modifiers()->attach($topping->id);

        $payload = $this->payload($product, [
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'modifier_ids' => [$topping->id]]],
        ]);

        $this->actingAs($admin)->postJson(route('pos.checkout'), $payload)->assertCreated();

        $this->assertSame(46, InventoryBatch::where('inventory_item_id', $oreo->id)->firstOrFail()->active_qty); // 2 x 2 pcs
        $this->assertSame(240, InventoryBatch::where('inventory_item_id', '!=', $oreo->id)->firstOrFail()->active_qty); // es krim 400-160
    }

    public function test_hpp_snapshot_stays_stable_after_the_recipe_changes(): void
    {
        [$admin, $owner, $product, $item] = $this->setup_world();
        $version1 = RecipeVersion::firstOrFail();

        $this->actingAs($admin)->postJson(route('pos.checkout'), $this->payload($product))->assertCreated();

        $this->actingAs($owner)->put(route('owner.products.recipe.update', $product), [
            'components' => [['inventory_item_id' => $item->id, 'quantity' => 100]],
        ])->assertRedirect();

        // order lama tidak berubah
        $first = OrderItem::firstOrFail();
        $this->assertSame(3200, $first->hpp_snapshot);
        $this->assertSame($version1->id, $first->recipe_version_id);

        // order baru memakai resep v2 (100 ml x 2 x Rp20 = Rp4.000)
        $this->actingAs($admin)->postJson(route('pos.checkout'), $this->payload($product))->assertCreated();

        $second = OrderItem::orderByDesc('id')->firstOrFail();
        $this->assertSame(4000, $second->hpp_snapshot);
        $this->assertNotSame($version1->id, $second->recipe_version_id);
    }

    public function test_stock_endpoint_reports_remaining_portions(): void
    {
        [$admin, , $product] = $this->setup_world();

        $this->actingAs($admin)->getJson(route('pos.stock'))
            ->assertOk()
            ->assertJsonFragment(['id' => $product->id, 'stock_left' => 5, 'available' => true]);
    }
}