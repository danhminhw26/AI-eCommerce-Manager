<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductImageTest extends TestCase
{
    use RefreshDatabase;

    private function as(string $role): User
    {
        $this->seed(RolePermissionSeeder::class);
        $u = User::create(['name' => $role, 'email' => "$role@example.test", 'password' => 'secret-pass-123']);
        $u->roles()->attach(Role::where('name', $role)->value('id'));
        return $u;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function product(): Product
    {
        return Product::create(['name' => 'Áo']);
    }

    private function upload(User $u, Product $p, UploadedFile $f)
    {
        return $this->actingAs($u)->postJson("/api/v1/products/{$p->id}/images", ['image' => $f]);
    }

    public function test_upload_stores_file_with_random_name_and_first_image_is_primary(): void
    {
        $p = $this->product();
        $m = $this->as('manager');
        $res = $this->upload($m, $p, UploadedFile::fake()->image('evil-name.jpg', 600, 400))->assertCreated();
        $res->assertJsonPath('is_primary', true)->assertJsonMissingPath('path');
        $img = ProductImage::first();
        Storage::disk('local')->assertExists($img->path);
        $this->assertStringNotContainsString('evil-name', $img->path);
        $this->assertSame('image/jpeg', $img->mime);
        $this->assertSame("/media/products/{$img->id}", $res->json('src'));

        $this->upload($m, $p, UploadedFile::fake()->image('b.png'))->assertCreated()->assertJsonPath('is_primary', false);
    }

    public function test_dangerous_or_oversized_files_are_rejected(): void
    {
        $p = $this->product();
        $m = $this->as('manager');
        $this->upload($m, $p, UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'))->assertUnprocessable();
        $this->upload($m, $p, UploadedFile::fake()->createWithContent('shell.jpg', '<?php echo 1;'))->assertUnprocessable();
        $this->upload($m, $p, UploadedFile::fake()->image('big.jpg')->size(4000))->assertUnprocessable();
        $this->upload($m, $p, UploadedFile::fake()->image('wide.jpg', 7000, 10))->assertUnprocessable();
        $this->assertSame(0, ProductImage::count());
    }

    public function test_image_count_per_product_is_limited(): void
    {
        $p = $this->product();
        for ($i = 0; $i < 8; $i++) {
            $p->images()->create(['path' => "x/$i.jpg", 'mime' => 'image/jpeg', 'sort_order' => $i, 'is_primary' => $i === 0]);
        }
        $this->upload($this->as('manager'), $p, UploadedFile::fake()->image('n.jpg'))->assertUnprocessable();
        $this->assertSame(8, $p->images()->count());
    }

    public function test_only_product_managers_can_change_images_but_viewers_can_see_them(): void
    {
        $p = $this->product();
        $viewer = $this->as('viewer');
        $this->upload($viewer, $p, UploadedFile::fake()->image('a.jpg'))->assertForbidden();

        $this->upload($this->as('manager'), $p, UploadedFile::fake()->image('a.jpg'))->assertCreated();
        $img = ProductImage::first();
        $res = $this->actingAs($viewer)->get("/media/products/{$img->id}")->assertOk();
        $this->assertSame('image/jpeg', $res->headers->get('Content-Type'));
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
        $this->actingAs($viewer)->deleteJson("/api/v1/images/{$img->id}")->assertForbidden();
    }

    public function test_media_requires_login_and_missing_file_is_404(): void
    {
        $p = $this->product();
        $this->upload($this->as('manager'), $p, UploadedFile::fake()->image('a.jpg'))->assertCreated();
        $img = ProductImage::first();
        auth()->logout();
        $this->get("/media/products/{$img->id}")->assertRedirect('/login');

        Storage::disk('local')->delete($img->path);
        $this->actingAs($this->as('staff'))->get("/media/products/{$img->id}")->assertNotFound();
    }

    public function test_delete_removes_file_and_promotes_next_image(): void
    {
        $p = $this->product();
        $m = $this->as('manager');
        $a = $this->upload($m, $p, UploadedFile::fake()->image('a.jpg'))->json('id');
        $b = $this->upload($m, $p, UploadedFile::fake()->image('b.jpg'))->json('id');
        $path = ProductImage::find($a)->path;

        $this->actingAs($m)->deleteJson("/api/v1/images/$a")->assertNoContent();
        Storage::disk('local')->assertMissing($path);
        $this->assertTrue(ProductImage::find($b)->is_primary);
    }

    public function test_set_primary_keeps_exactly_one_primary(): void
    {
        $p = $this->product();
        $m = $this->as('manager');
        $a = $this->upload($m, $p, UploadedFile::fake()->image('a.jpg'))->json('id');
        $b = $this->upload($m, $p, UploadedFile::fake()->image('b.jpg'))->json('id');
        $this->actingAs($m)->putJson("/api/v1/images/$b/primary")->assertOk();
        $this->assertSame([$b], $p->images()->where('is_primary', true)->pluck('id')->all());
        $this->assertFalse(ProductImage::find($a)->is_primary);
    }

    public function test_product_list_includes_image_sources_without_disk_paths(): void
    {
        $p = $this->product();
        $m = $this->as('manager');
        $this->upload($m, $p, UploadedFile::fake()->image('a.jpg'))->assertCreated();
        $res = $this->actingAs($m)->getJson('/api/v1/products')->assertOk();
        $this->assertStringStartsWith('/media/products/', $res->json('data.0.images.0.src'));
        $this->assertStringNotContainsString('product-images', $res->getContent());
    }
}
