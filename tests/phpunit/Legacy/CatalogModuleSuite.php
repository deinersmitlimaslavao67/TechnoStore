<?php

declare(strict_types=1);

use App\Core\Request;
use App\Core\SessionInterface;
use App\Domain\Entity\Category;
use App\Domain\Entity\Product;
use App\Domain\Entity\StoreSettings;
use App\Domain\Entity\User;
use App\Domain\Enum\Role;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Repository\Contract\CategoryRepositoryInterface;
use App\Repository\Contract\ProductRepositoryInterface;
use App\Repository\Contract\StoreSettingsRepositoryInterface;
use App\Repository\Contract\UserRepositoryInterface;
use App\Http\Request\CategoryRequest;
use App\Services\CategoryService;
use App\Http\Request\ImageUrlValidator;
use App\Http\Request\ProductRequest;
use App\Services\ProductService;
use App\Http\Request\StoreSettingsRequest;
use App\Services\StoreSettingsService;
use App\Services\TrashService;
use App\Services\UserAdminService;

final class FakeProductRepo implements ProductRepositoryInterface
{
    public array $adminProducts = [
        10 => ['id_producto' => 10, 'nombre' => 'Laptop', 'stock' => 5],
    ];
    public array $deleted = [
        20 => ['id_producto' => 20, 'nombre' => 'Cable', 'activa' => 0],
        21 => ['id_producto' => 21, 'nombre' => 'Hub', 'activa' => 1],
    ];
    public array $stockUpdates = [];
    public array $restoredIds = [];
    public ?Product $createdProduct = null;

    public function getCatalog(): array { return []; }
    public function getCatalogView(): array { return []; }
    public function getFeatured(): array { return []; }
    public function search(string $query): array { return [['nombre' => $query]]; }
    public function findPublicById(int $id): ?array { return $this->adminProducts[$id] ?? null; }
    public function listAdmin(): array { return array_values($this->adminProducts); }
    public function findAdminById(int $id): ?array { return $this->adminProducts[$id] ?? null; }
    public function create(Product $product): void { $this->createdProduct = $product; }
    public function update(int $id, Product $product): void { $this->createdProduct = $product; }
    public function softDelete(int $id): void {}

    public function updateStock(int $productId, int $newStock): void
    {
        $this->stockUpdates[] = [$productId, $newStock];
    }

    public function listDeleted(): array
    {
        return array_values($this->deleted);
    }

    public function findDeletedCategoryStatus(int $id): ?array
    {
        if (!isset($this->deleted[$id])) {
            return null;
        }
        return ['activa' => $this->deleted[$id]['activa']];
    }

    public function restore(int $id): void
    {
        $this->restoredIds[] = $id;
    }
}

final class FakeCategoryRepo implements CategoryRepositoryInterface
{
    public array $deleted = [3 => ['id_categoria' => 3, 'nombre' => 'Audio']];
    public array $restoredIds = [];
    public ?Category $saved = null;

    public function listActive(): array { return [['id_categoria' => 1, 'nombre' => 'Periféricos']]; }
    public function create(Category $category): void { $this->saved = $category; }
    public function update(int $id, Category $category): void { $this->saved = $category; }
    public function softDelete(int $id): void {}
    public function listDeleted(): array { return array_values($this->deleted); }
    public function existsDeleted(int $id): bool { return isset($this->deleted[$id]); }
    public function restore(int $id): void { $this->restoredIds[] = $id; }
}

final class FakeStoreSettingsRepo implements StoreSettingsRepositoryInterface
{
    public ?StoreSettings $saved = null;
    public function getPublic(): ?array { return ['nombre_tienda' => 'TechnoStore']; }
    public function getAdmin(): ?array { return ['nombre_tienda' => 'TechnoStore']; }
    public function save(StoreSettings $settings): void { $this->saved = $settings; }
}

final class FakeTrashUserRepo implements UserRepositoryInterface
{
    public array $restoredIds = [];

    public function findForLogin(string $correo): ?User { return null; }
    public function findActiveByEmail(string $correo): ?User { return null; }
    public function findProfileById(int $userId): ?User { return null; }
    public function findActiveById(int $userId): ?User { return null; }
    public function existsActive(int $userId): bool { return false; }
    public function getPasswordHashById(int $userId): string { return ''; }
    public function updatePasswordHash(int $userId, string $hash, bool $requireActive = false): void {}
    public function register(User $user, string $passwordHash): User { throw new RuntimeException('unused'); }
    public function updateProfile(int $userId, array $profileData): void {}
    public function listActive(): array { return []; }
    public function changeRole(int $userId, string $role): void {}
    public function softDelete(int $userId): void {}

    public function listDeleted(): array
    {
        return [
            new User(
                nombre: 'Ana',
                apellido: 'Pérez',
                correo: 'ana@test.com',
                rol: Role::Cliente,
                id: 9
            ),
        ];
    }

    public function restore(int $userId): bool
    {
        if ($userId !== 9) {
            return false;
        }
        $this->restoredIds[] = $userId;
        return true;
    }
}

final class FakeSessionForTrash implements SessionInterface
{
    public function getUser(): ?array { return null; }
    public function setUser(array $user): void {}
    public function updateUser(array $fields): void {}
    public function clear(): void {}
    public function regenerate(): void {}
    public function get(string $key, mixed $default = null): mixed { return $default; }
    public function set(string $key, mixed $value): void {}
}

function testImageUrlValidator(): void
{
    assertSame(true, ImageUrlValidator::isSafeImageUrl('img/logo.png'));
    assertSame(true, ImageUrlValidator::isSafeImageUrl('https://cdn.example.com/foto.jpg'));
    assertSame(false, ImageUrlValidator::isSafeImageUrl(''));
    assertSame(false, ImageUrlValidator::isSafeImageUrl('/abs/path.png'));
    assertSame(false, ImageUrlValidator::isSafeImageUrl('javascript:alert(1)'));
    assertSame(false, ImageUrlValidator::isSafeImageUrl('https://cdn.example.com/bad path.png'));
}

function testFormRequestsValidateAndEntitiesRemainClean(): void
{
    $prodReq = ProductRequest::fromArray([
        'id_categoria' => '2',
        'nombre' => ' Mouse Pro ',
        'precio' => '99000',
        'stock' => '12',
        'imagen_url' => 'img/mouse.png',
        'destacado' => '1',
    ]);
    $prod = $prodReq->toEntity();
    assertSame('Mouse Pro', $prod->name);
    assertSame(12, $prod->stock);

    $badProd = false;
    try {
        ProductRequest::fromArray(['id_categoria' => 1, 'nombre' => '', 'precio' => -5, 'stock' => 1]);
    } catch (ValidationException) {
        $badProd = true;
    }
    assertSame(true, $badProd);

    $catReq = CategoryRequest::fromArray(['nombre' => ' Monitores ', 'descripcion' => ' 4K ']);
    assertSame('Monitores', $catReq->toEntity()->name);

    $badCat = false;
    try {
        CategoryRequest::fromArray(['nombre' => '   ']);
    } catch (ValidationException) {
        $badCat = true;
    }
    assertSame(true, $badCat);

    $storeReq = StoreSettingsRequest::fromArray([
        'nombre_tienda' => 'TechnoStore',
        'color_primario' => '#112233',
        'color_secundario' => '#AABBCC',
        'logo_url' => 'img/logo.png',
        'correo_contacto' => 'contacto@technostore.test',
    ]);
    $storeEntity = $storeReq->toEntity(1);
    assertSame('#112233', $storeEntity->primaryColor);
    assertSame('contacto@technostore.test', $storeEntity->contactEmail?->value);

    $badStore = false;
    try {
        StoreSettingsRequest::fromArray([
            'nombre_tienda' => 'TechnoStore',
            'color_primario' => 'red',
            'color_secundario' => '#AABBCC',
        ]);
    } catch (ValidationException) {
        $badStore = true;
    }
    assertSame(true, $badStore);

    // Entities no longer enforce form validation themselves
    $rawCategory = new Category('');
    assertSame('', $rawCategory->name);
}

function testProductStockByIdAndTrashService(): void
{
    $prodRepo = new FakeProductRepo();
    $catRepo = new FakeCategoryRepo();
    $storeRepo = new FakeStoreSettingsRepo();
    $userRepo = new FakeTrashUserRepo();

    $productService = new ProductService($prodRepo);
    $categoryService = new CategoryService($catRepo);
    $storeService = new StoreSettingsService($storeRepo);
    $userAdminService = new UserAdminService($userRepo, new FakeSessionForTrash());

    $productService->updateStock(10, 25);
    assertSame([[10, 25]], $prodRepo->stockUpdates);

    $notFoundStock = false;
    try {
        $productService->updateStock(999, 5);
    } catch (NotFoundException) {
        $notFoundStock = true;
    }
    assertSame(true, $notFoundStock);

    $trash = new TrashService([$productService, $categoryService, $userAdminService]);
    assertSame(2, count($trash->listDeleted('producto')));
    assertSame(1, count($trash->listDeleted('categoria')));
    assertSame(1, count($trash->listDeleted('usuario')));

    $blockedByInactiveCat = false;
    try {
        $trash->restore('producto', 20);
    } catch (ValidationException) {
        $blockedByInactiveCat = true;
    }
    assertSame(true, $blockedByInactiveCat);

    $trash->restore('producto', 21);
    $trash->restore('categoria', 3);
    $trash->restore('usuario', 9);
    assertSame([21], $prodRepo->restoredIds);
    assertSame([3], $catRepo->restoredIds);
    assertSame([9], $userRepo->restoredIds);

    $invalidType = false;
    try {
        $trash->listDeleted('desconocido');
    } catch (ValidationException) {
        $invalidType = true;
    }
    assertSame(true, $invalidType);

    $storeService->save(4, StoreSettingsRequest::fromArray([
        'nombre_tienda' => 'Mi Tienda',
        'color_primario' => '#1F4E79',
        'color_secundario' => '#FFF2CC',
    ]));
    assertSame('Mi Tienda', $storeRepo->saved?->storeName);
    assertSame(4, $storeRepo->saved?->userId);

    // Public controller & CategoryAdminController accept Request cleanly
    $req = new Request('GET', ['q' => 'gpu', 'id_producto' => '10']);
    assertSame('gpu', $req->input('q'));
    assertSame('10', $req->input('id_producto'));
}

testImageUrlValidator();
testFormRequestsValidateAndEntitiesRemainClean();
testProductStockByIdAndTrashService();
