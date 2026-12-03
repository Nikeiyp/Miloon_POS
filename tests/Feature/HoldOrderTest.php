<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\HoldOrder;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class HoldOrderTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'name' => 'Ara', 'email' => 'ara@test.local', 'password' => 'password',
            'role' => 'admin', 'status' => 'active',
        ]);
    }

    private function product(int $price = 10000, string $status = 'active'): Product
    {
        $category = Category::create(['name' => 'Ice Cream']);

        return Product::create([
            'category_id' => $category->id, 'name' => 'Es Cone', 'base_price' => $price, 'status' => $status,
        ]);
    }

    private function holdPayload(Product $product): array
    {
        return [
            'order_type' => 'dine_in',
            'note' => 'Tanpa saus',
            'customer' => null,
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'modifier_ids' => []]],
        ];
    }

    private function checkoutPayload(Product $product, array $override = []): array
    {
        return array_merge([
            'request_key' => (string) Str::uuid(),
            'order_type' => 'dine_in',
            'payment_method' => 'cash',
            'cash_received' => 50000,
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'modifier_ids' => []]],
        ], $override);
    }

    public function test_hold_saves_a_draft_without_creating_an_order(): void
    {
        $product = $this->product();

        $this->actingAs($this->admin())
            ->postJson(route('pos.holds.store'), $this->holdPayload($product))
            ->assertCreated()
            ->assertJsonPath('open_count', 1);

        $this->assertDatabaseCount('hold_orders', 1);
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(0, DB::table('order_sequences')->count()); // hold tidak memakai nomor order
    }

    public function test_resume_uses_current_prices(): void
    {
        $admin = $this->admin();
        $product = $this->product(10000);

        $id = $this->actingAs($admin)->postJson(route('pos.holds.store'), $this->holdPayload($product))->json('hold.id');

        $product->update(['base_price' => 12000]);

        $this->actingAs($admin)->getJson(route('pos.holds.show', $id))
            ->assertOk()
            ->assertJsonPath('lines.0.price', 12000)
            ->assertJsonPath('lines.0.qty', 2);
    }

    public function test_resume_drops_products_that_are_no_longer_available(): void
    {
        $admin = $this->admin();
        $product = $this->product();

        $id = $this->actingAs($admin)->postJson(route('pos.holds.store'), $this->holdPayload($product))->json('hold.id');

        $product->update(['status' => 'unavailable']);

        $response = $this->actingAs($admin)->getJson(route('pos.holds.show', $id))->assertOk();

        $this->assertCount(0, $response->json('lines'));
        $this->assertCount(1, $response->json('warnings'));
    }

    public function test_checkout_from_hold_converts_it_exactly_once(): void
    {
        $admin = $this->admin();
        $product = $this->product();

        $holdId = $this->actingAs($admin)->postJson(route('pos.holds.store'), $this->holdPayload($product))->json('hold.id');

        $first = $this->checkoutPayload($product, ['hold_id' => $holdId]);

        $this->actingAs($admin)->postJson(route('pos.checkout'), $first)
            ->assertCreated()
            ->assertJsonPath('open_holds', 0);

        $this->assertDatabaseHas('hold_orders', ['id' => $holdId, 'status' => 'converted']);

        // retry request yang sama -> duplicate, bukan error
        $this->actingAs($admin)->postJson(route('pos.checkout'), $first)
            ->assertOk()
            ->assertJsonPath('duplicate', true);

        // percobaan baru (key beda) atas hold yang sama -> ditolak
        $this->actingAs($admin)
            ->postJson(route('pos.checkout'), $this->checkoutPayload($product, ['hold_id' => $holdId]))
            ->assertUnprocessable();

        $this->assertDatabaseCount('orders', 1);
    }

    public function test_discard_is_idempotent_and_removes_hold_from_list(): void
    {
        $admin = $this->admin();
        $id = $this->actingAs($admin)
            ->postJson(route('pos.holds.store'), $this->holdPayload($this->product()))
            ->json('hold.id');

        $this->actingAs($admin)->deleteJson(route('pos.holds.destroy', $id))->assertOk()->assertJsonPath('open_count', 0);
        $this->actingAs($admin)->deleteJson(route('pos.holds.destroy', $id))->assertOk();

        $this->actingAs($admin)->getJson(route('pos.holds.index'))->assertOk()->assertJsonCount(0, 'holds');
    }

    public function test_open_hold_limit_is_enforced(): void
    {
        $admin = $this->admin();
        $product = $this->product();

        for ($i = 1; $i <= 20; $i++) {
            HoldOrder::create([
                'hold_number' => 'T'.$i, 'created_by' => $admin->id, 'order_type' => 'dine_in',
                'cart' => ['items' => [], 'customer' => null], 'status' => 'open',
                'expires_at' => now()->addHour(),
            ]);
        }

        $this->actingAs($admin)
            ->postJson(route('pos.holds.store'), $this->holdPayload($product))
            ->assertUnprocessable();
    }
}