<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StorefrontTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_persian_homepage_and_listing_render_utf8(): void
    {
        $this->seed();
        $this->get('/')->assertOk()->assertSee('کیدوکی');
        $this->get('/products?q=سرهمی')->assertOk()->assertSee('سرهمی');
    }

    public function test_storefront_footer_exposes_the_official_enamad_trust_seal(): void
    {
        $response = $this->get('/')->assertOk();
        $html = $response->getContent();
        $verificationCode = 'GviOAGTk0Wtklfj9zgXaahbpCEZjkR4F';

        $this->assertStringContainsString("<a referrerpolicy='origin' target='_blank' href='https://trustseal.enamad.ir/?id=8820788&Code={$verificationCode}'><img referrerpolicy='origin' src='https://trustseal.enamad.ir/logo.aspx?id=8820788&Code={$verificationCode}'", $html);
        $this->assertStringContainsString("alt='' style='cursor:pointer' code='{$verificationCode}'", $html);
        $this->assertStringNotContainsString('rel="noopener noreferrer"', $html);
    }

    public function test_product_cards_keep_featured_and_discount_badges_separate(): void
    {
        $products = [
            ['name' => 'Normal card', 'slug' => 'normal-card', 'is_featured' => false, 'price' => 1000, 'compare' => null],
            ['name' => 'Featured card', 'slug' => 'featured-card', 'is_featured' => true, 'price' => 1000, 'compare' => null],
            ['name' => 'Discount card', 'slug' => 'discount-card', 'is_featured' => false, 'price' => 800, 'compare' => 1000],
            ['name' => 'Featured discount card', 'slug' => 'featured-discount-card', 'is_featured' => true, 'price' => 800, 'compare' => 1000],
        ];

        foreach ($products as $productData) {
            $product = Product::create([
                'name' => $productData['name'],
                'slug' => $productData['slug'],
                'is_active' => true,
                'is_featured' => $productData['is_featured'],
            ]);

            $product->variants()->create([
                'sku' => strtoupper($productData['slug']),
                'size' => '3Y',
                'color_name' => 'Pink',
                'price_toman' => $productData['price'],
                'compare_at_price_toman' => $productData['compare'],
                'stock_quantity' => 2,
                'is_active' => true,
            ]);
        }

        $html = $this->get(route('products.index'))->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'product-card__featured-badge'));
        $this->assertSame(2, substr_count($html, 'product-card__badge product-card__badge--offer'));
        $this->assertStringContainsString('product-card__title-row', $html);
        $this->assertStringContainsString('20٪</bdi> تخفیف', $html);
        $this->assertStringNotContainsString('>0٪</bdi>', $html);
        $this->assertStringNotContainsString('product-card__badge">منتخب', $html);
    }

    public function test_product_detail_status_badges_follow_featured_and_real_discounts(): void
    {
        $cases = [
            ['slug' => 'detail-normal', 'featured' => false, 'price' => 1000, 'compare' => null, 'featuredBadge' => false, 'discountBadge' => false],
            ['slug' => 'detail-featured', 'featured' => true, 'price' => 1000, 'compare' => null, 'featuredBadge' => true, 'discountBadge' => false],
            ['slug' => 'detail-discount', 'featured' => false, 'price' => 800, 'compare' => 1000, 'featuredBadge' => false, 'discountBadge' => true],
            ['slug' => 'detail-featured-discount', 'featured' => true, 'price' => 800, 'compare' => 1000, 'featuredBadge' => true, 'discountBadge' => true],
            ['slug' => 'detail-no-reduction', 'featured' => false, 'price' => 1000, 'compare' => 1000, 'featuredBadge' => false, 'discountBadge' => false],
            ['slug' => 'detail-zero-percent', 'featured' => false, 'price' => 1000, 'compare' => 1001, 'featuredBadge' => false, 'discountBadge' => false],
        ];

        foreach ($cases as $case) {
            $product = Product::create([
                'name' => $case['slug'],
                'slug' => $case['slug'],
                'is_active' => true,
                'is_featured' => $case['featured'],
            ]);
            $product->variants()->create([
                'sku' => strtoupper($case['slug']),
                'size' => '3Y',
                'color_name' => 'Pink',
                'price_toman' => $case['price'],
                'compare_at_price_toman' => $case['compare'],
                'stock_quantity' => 2,
                'is_active' => true,
            ]);

            $html = $this->get(route('products.show', $product))->assertOk()->getContent();

            $this->assertSame($case['featuredBadge'], str_contains($html, 'data-featured-badge'));
            $this->assertSame($case['discountBadge'], str_contains($html, 'data-variant-discount-badge'));
            if ($case['discountBadge']) {
                $this->assertStringContainsString('data-variant-discount>20</bdi>', $html);
            }
        }
    }

    public function test_product_detail_exposes_variant_prices_for_dynamic_discount_updates(): void
    {
        $product = Product::create(['name' => 'Variant detail', 'slug' => 'variant-detail', 'is_active' => true, 'is_featured' => true]);
        $discountedVariant = $product->variants()->create([
            'sku' => 'VARIANT-DETAIL-1', 'size' => '3Y', 'color_name' => 'Pink', 'price_toman' => 800,
            'compare_at_price_toman' => 1000, 'stock_quantity' => 2, 'is_active' => true,
        ]);
        $regularVariant = $product->variants()->create([
            'sku' => 'VARIANT-DETAIL-2', 'size' => '4Y', 'color_name' => 'Blue', 'price_toman' => 1000,
            'compare_at_price_toman' => null, 'stock_quantity' => 2, 'is_active' => true,
        ]);

        $html = $this->get(route('products.show', $product))->assertOk()->getContent();

        $this->assertStringContainsString('data-variant-discount-badge', $html);
        $this->assertStringContainsString('value="'.$discountedVariant->id.'" data-color="Pink" data-size="3Y" data-price="800" data-compare="1000"', $html);
        $this->assertStringContainsString('value="'.$regularVariant->id.'" data-color="Blue" data-size="4Y" data-price="1000" data-compare=""', $html);
    }

    public function test_cart_rejects_quantity_above_stock_and_accepts_valid_variant(): void
    {
        $this->seed();
        $variant = Product::firstOrFail()->variants()->firstOrFail();
        $this->post(route('cart.add'), ['variant_id' => $variant->id, 'quantity' => 9])->assertRedirect();
        $this->post(route('cart.add'), ['variant_id' => $variant->id, 'quantity' => 9])->assertSessionHasErrors('variant_id');
        $this->post(route('cart.add'), ['variant_id' => $variant->id, 'quantity' => 2])->assertRedirect(route('cart'));
        $this->get(route('cart'))->assertOk()->assertSee('1,780,000');
    }

    public function test_guest_checkout_creates_pending_order_and_reserves_stock_without_deducting_physical_stock(): void
    {
        $this->seed();
        $variant = Product::firstOrFail()->variants()->firstOrFail();
        $this->post(route('cart.add'), ['variant_id' => $variant->id, 'quantity' => 2]);
        $this->post(route('checkout.store'), ['recipient_name' => 'آزمایش', 'phone' => '09120000000', 'address' => 'تهران', 'postal_code' => '1234567890'])->assertRedirect();
        $this->assertDatabaseHas('orders', ['subtotal_toman' => 1780000, 'status' => 'pending_payment', 'currency' => 'IRR']);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(8, $variant->fresh()->stock_quantity);
        $this->assertSame(2, $variant->fresh()->reserved_quantity);
        $this->assertDatabaseHas('stock_reservations', ['quantity' => 2, 'status' => 'active']);
    }

    public function test_json_cart_add_stays_on_the_current_page_and_returns_drawer_summary(): void
    {
        $product = Product::create(['name' => 'Drawer item', 'slug' => 'drawer-item', 'is_active' => true]);
        $variant = $product->variants()->create(['sku' => 'DRAWER-1', 'size' => '45', 'color_name' => 'Pink', 'price_toman' => 125000, 'stock_quantity' => 4, 'is_active' => true]);

        $response = $this->postJson(route('cart.add'), ['variant_id' => $variant->id, 'quantity' => 2]);

        $response->assertOk()->assertJsonPath('item.name', 'Drawer item')->assertJsonPath('item.quantity', 2)->assertJsonPath('item.price_toman', 125000)->assertJsonPath('cart_items_count', 2);
        $this->assertSame([$variant->id => 2], session('cart'));
    }

    public function test_missing_local_demo_assets_do_not_emit_broken_preview_urls(): void
    {
        $this->seed();

        $this->get('/')->assertOk()->assertDontSee('/_local-preview/images/', false);
        $this->get(route('products.show', Product::firstOrFail()))
            ->assertOk()
            ->assertSee('product-media__fallback', false);
    }

    public function test_existing_product_image_uses_the_public_storage_url(): void
    {
        Storage::fake('public');
        $product = Product::create(['name' => 'Visible product', 'slug' => 'visible-product', 'is_active' => true]);
        $product->variants()->create([
            'sku' => 'VISIBLE-1', 'size' => '3Y', 'color_name' => 'Pink', 'price_toman' => 1000,
            'stock_quantity' => 2, 'is_active' => true,
        ]);
        $imagePath = 'products/'.$product->id.'/cover.jpg';
        Storage::disk('public')->put($imagePath, 'image');
        $product->images()->create(['path' => $imagePath, 'alt_text' => 'Cover', 'sort_order' => 0, 'is_cover' => true]);

        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('/storage/'.$imagePath, false);
    }

    public function test_product_gallery_uses_the_cover_image_even_when_it_is_not_first_in_storage_order(): void
    {
        Storage::fake('public');
        $product = Product::create(['name' => 'Gallery product', 'slug' => 'gallery-product', 'is_active' => true]);
        $product->variants()->create([
            'sku' => 'GALLERY-1', 'size' => '3Y', 'color_name' => 'Pink', 'price_toman' => 1000,
            'stock_quantity' => 2, 'is_active' => true,
        ]);
        $firstPath = 'products/'.$product->id.'/side.jpg';
        $coverPath = 'products/'.$product->id.'/cover.jpg';
        Storage::disk('public')->put($firstPath, 'side-image');
        Storage::disk('public')->put($coverPath, 'cover-image');
        Storage::disk('public')->put('products/'.$product->id.'/cover-400.webp', 'cover-small');
        $product->images()->create([
            'path' => $firstPath, 'width' => 600, 'height' => 800, 'alt_text' => 'Side view',
            'sort_order' => 0, 'is_cover' => false,
        ]);
        $cover = $product->images()->create([
            'path' => $coverPath, 'width' => 1200, 'height' => 1500, 'alt_text' => 'Front view',
            'sort_order' => 1, 'is_cover' => true,
        ]);

        $html = $this->get(route('products.show', $product))->assertOk()->getContent();

        $this->assertStringContainsString('/storage/'.$coverPath, $html);
        $this->assertStringContainsString('alt="Front view" width="1200" height="1500"', $html);
        $this->assertStringContainsString('/storage/products/'.$product->id.'/cover-400.webp 400w', $html);
        $this->assertStringContainsString('data-gallery-thumbnails', $html);
        $this->assertStringContainsString('data-gallery-image="'.Storage::disk('public')->url($coverPath).'"', $html);
        $this->assertStringContainsString('aria-pressed="true"', $html);
        $this->assertStringContainsString('data-gallery-alt="Front view"', $html);
        $this->assertStringContainsString('data-gallery-width="1200"', $html);
        $this->assertStringContainsString('loading="lazy" decoding="async"', $html);
        $this->assertTrue($cover->is_cover);
    }

    public function test_single_image_product_has_a_prioritized_main_image_without_a_thumbnail_strip(): void
    {
        Storage::fake('public');
        $product = Product::create(['name' => 'Single image product', 'slug' => 'single-image-product', 'is_active' => true]);
        $product->variants()->create([
            'sku' => 'SINGLE-GALLERY-1', 'size' => '3Y', 'color_name' => 'Pink', 'price_toman' => 1000,
            'stock_quantity' => 2, 'is_active' => true,
        ]);
        $imagePath = 'products/'.$product->id.'/single.jpg';
        Storage::disk('public')->put($imagePath, 'single-image');
        $product->images()->create([
            'path' => $imagePath, 'width' => 800, 'height' => 1000, 'alt_text' => 'Single image',
            'sort_order' => 0, 'is_cover' => true,
        ]);

        $html = $this->get(route('products.show', $product))->assertOk()->getContent();

        $this->assertStringContainsString('data-gallery-active-image', $html);
        $this->assertStringContainsString('alt="Single image" width="800" height="1000"', $html);
        $this->assertStringContainsString('loading="eager"', $html);
        $this->assertStringContainsString('decoding="async"', $html);
        $this->assertStringContainsString('fetchpriority="high"', $html);
        $this->assertStringNotContainsString('data-gallery-thumbnails', $html);
    }

    public function test_product_without_images_keeps_the_existing_gallery_fallback(): void
    {
        $product = Product::create(['name' => 'Image fallback product', 'slug' => 'image-fallback-product', 'is_active' => true]);
        $product->variants()->create([
            'sku' => 'FALLBACK-GALLERY-1', 'size' => '3Y', 'color_name' => 'Pink', 'price_toman' => 1000,
            'stock_quantity' => 2, 'is_active' => true,
        ]);

        $html = $this->get(route('products.show', $product))->assertOk()->getContent();

        $this->assertStringContainsString('product-media__fallback', $html);
        $this->assertStringNotContainsString('data-gallery-thumbnails', $html);
        $this->assertStringNotContainsString('data-gallery-active-image', $html);
    }

    public function test_product_page_exposes_only_real_active_variant_combinations(): void
    {
        $product = Product::create(['name' => 'Choice product', 'slug' => 'choice-product', 'is_active' => true]);
        $available = $product->variants()->create(['sku' => 'CHOICE-1', 'size' => '3Y', 'color_name' => 'Pink', 'price_toman' => 1000, 'stock_quantity' => 2, 'is_active' => true]);
        $product->variants()->create(['sku' => 'CHOICE-2', 'size' => '4Y', 'color_name' => 'Blue', 'price_toman' => 1000, 'stock_quantity' => 2, 'is_active' => false]);

        $this->get(route('products.show', $product))->assertOk()->assertSee('value="'.$available->id.'"', false)->assertDontSee('value="'.($available->id + 1).'"', false);
    }

    public function test_cart_rejects_a_variant_that_is_not_active(): void
    {
        $product = Product::create(['name' => 'Inactive item', 'slug' => 'inactive-item', 'is_active' => true]);
        $variant = $product->variants()->create(['sku' => 'INACTIVE-1', 'size' => '3Y', 'color_name' => 'Pink', 'price_toman' => 1000, 'stock_quantity' => 2, 'is_active' => false]);

        $this->post(route('cart.add'), ['variant_id' => $variant->id, 'quantity' => 1])->assertNotFound();
    }

    public function test_product_media_uses_lazy_loading_dimensions_and_responsive_sources(): void
    {
        Storage::fake('public');
        $product = Product::create(['name' => 'Responsive product', 'slug' => 'responsive-product', 'is_active' => true]);
        $product->variants()->create([
            'sku' => 'RESPONSIVE-1', 'size' => '3Y', 'color_name' => 'Pink', 'price_toman' => 1000,
            'stock_quantity' => 2, 'is_active' => true,
        ]);
        $imagePath = 'products/'.$product->id.'/cover.jpg';
        Storage::disk('public')->put($imagePath, 'image');
        Storage::disk('public')->put('products/'.$product->id.'/cover-400.webp', 'small');
        $product->images()->create(['path' => $imagePath, 'width' => 1200, 'height' => 1500, 'alt_text' => 'Cover', 'sort_order' => 0, 'is_cover' => true]);

        $this->get(route('products.index'))
            ->assertOk()
            ->assertSee('loading="lazy"', false)
            ->assertSee('width="1200" height="1500"', false)
            ->assertSee('/storage/products/'.$product->id.'/cover-400.webp 400w', false);
    }

    public function test_public_category_page_does_not_repeat_subcategories_as_top_chips(): void
    {
        $parent = Category::create(['name' => 'Outerwear', 'slug' => 'outerwear', 'is_active' => true]);
        $child = Category::create(['name' => 'Coats', 'slug' => 'coats', 'parent_id' => $parent->id, 'is_active' => true]);

        $response = $this->get(route('categories.show', $parent))->assertOk();

        $response->assertDontSee('<nav class="mb-5 flex flex-wrap gap-2"', false);
        $this->assertDatabaseHas('categories', ['id' => $child->id, 'parent_id' => $parent->id]);
    }

    public function test_checkout_responses_are_private_and_uncached(): void
    {
        $this->get(route('checkout'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');
    }

    public function test_homepage_uses_active_managed_banner_media(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('banners/managed.jpg', 'image');
        Banner::create([
            'title' => 'Managed hero', 'subtitle' => 'Managed subtitle',
            'desktop_image_path' => 'banners/managed.jpg', 'alt_text' => 'Managed hero image',
            'position' => 'hero', 'sort_order' => 0, 'is_active' => true, 'cta_url' => '/products',
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('/storage/banners/managed.jpg', false)
            ->assertSee('Managed hero');
    }

    public function test_homepage_renders_ordered_active_hero_campaign_slides(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('banners/first.jpg', 'image');
        Storage::disk('public')->put('banners/second.jpg', 'image');
        Banner::create([
            'title' => 'First campaign', 'subtitle' => 'First', 'desktop_image_path' => 'banners/first.jpg',
            'alt_text' => 'First campaign image', 'position' => 'hero', 'sort_order' => 2, 'is_active' => true,
        ]);
        Banner::create([
            'title' => 'Second campaign', 'subtitle' => 'Second', 'desktop_image_path' => 'banners/second.jpg',
            'alt_text' => 'Second campaign image', 'position' => 'hero', 'sort_order' => 1, 'is_active' => true,
        ]);
        Banner::create([
            'title' => 'Hidden campaign', 'subtitle' => 'Hidden', 'desktop_image_path' => 'banners/second.jpg',
            'alt_text' => 'Hidden campaign image', 'position' => 'hero', 'sort_order' => 0, 'is_active' => false,
        ]);

        $response = $this->get(route('home'));

        $response->assertOk()->assertSee('First campaign')->assertSee('Second campaign')->assertDontSee('Hidden campaign')->assertSee('data-campaign-slider', false)->assertSee('data-campaign-dot="1"', false);
        $this->assertSame(2, substr_count($response->getContent(), 'class="campaign-slide campaign-slide--'));
    }
}
