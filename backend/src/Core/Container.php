<?php

declare(strict_types=1);

namespace App\Core;

use App\Controllers\AuthController;
use App\Controllers\CartController;
use App\Controllers\CatalogController;
use App\Controllers\CategoryAdminController;
use App\Controllers\CsrfController;
use App\Controllers\FeedbackController;
use App\Controllers\GeoController;
use App\Controllers\HealthController;
use App\Controllers\OrderController;
use App\Controllers\ProductAdminController;
use App\Controllers\ProfileController;
use App\Controllers\ReportController;
use App\Controllers\ResourceController;
use App\Controllers\StoreController;
use App\Controllers\TrashController;
use App\Controllers\UploadController;
use App\Controllers\UserAdminController;
use App\Controllers\WalletController;
use App\Core\Middleware\AdminMiddleware;
use App\Core\Middleware\AuthMiddleware;
use App\Core\Middleware\CsrfMiddleware;
use App\Core\Middleware\SessionGuard;
use App\Domain\Event\EventDispatcher;
use App\Domain\Event\EventDispatcherInterface;
use App\Domain\Event\OrderStatusChanged;
use App\Infrastructure\Mail\MailConfig;
use App\Infrastructure\Mail\MailerInterface;
use App\Infrastructure\Mail\NullMailer;
use App\Infrastructure\Mail\SmtpMailer;
use App\Infrastructure\Mail\Template\OrderMailTemplate;
use App\Infrastructure\Mail\Template\PasswordResetMailTemplate;
use App\Report\DeliveredOrdersReport;
use App\Report\PendingOrdersReport;
use App\Report\ReportRegistry;
use App\Report\ShippedOrdersReport;
use App\Report\TopAndBottomProductsReport;
use App\Report\UsersWithOrdersReport;
use App\Report\UsersWithoutOrdersReport;
use App\Repository\Contract\CartRepositoryInterface;
use App\Repository\Contract\CategoryRepositoryInterface;
use App\Repository\Contract\OrderNotificationRepositoryInterface;
use App\Repository\Contract\OrderRepositoryInterface;
use App\Repository\Contract\ProductRepositoryInterface;
use App\Repository\Contract\StoreSettingsRepositoryInterface;
use App\Repository\Contract\TransactionManagerInterface;
use App\Repository\Contract\UserRepositoryInterface;
use App\Repository\Contract\WalletRepositoryInterface;
use App\Repository\Pdo\FeedbackRepository;
use App\Repository\Pdo\PasswordResetTokenRepository;
use App\Repository\Pdo\PdoCartRepository;
use App\Repository\Pdo\PdoCategoryRepository;
use App\Repository\Pdo\PdoOrderNotificationRepository;
use App\Repository\Pdo\PdoOrderRepository;
use App\Repository\Pdo\PdoProductRepository;
use App\Repository\Pdo\PdoStoreSettingsRepository;
use App\Repository\Pdo\PdoUserRepository;
use App\Repository\Pdo\PdoWalletRepository;
use App\Repository\Pdo\ReportRepository;
use App\Repository\Pdo\TransactionManager;
use App\Services\AuthService;
use App\Services\CartService;
use App\Services\CategoryService;
use App\Services\Contract\ExporterInterface;
use App\Services\FeedbackService;
use App\Services\Contract\GeoProviderInterface;
use App\Services\Contract\ImageStorageInterface;
use App\Infrastructure\Storage\LocalImageStorage;
use App\Services\MailerService;
use App\Services\Contract\NotificationServiceInterface;
use App\Infrastructure\Geo\NominatimGeoProvider;
use App\Services\Contract\OrderNotifierInterface;
use App\Services\OrderService;
use App\Services\OrderStatusNotificationListener;
use App\Services\Contract\PasswordHasherInterface;
use App\Services\PasswordResetService;
use App\Infrastructure\Security\PhpPasswordHasher;
use App\Services\ProductService;
use App\Services\ProfileService;
use App\Services\ReceiptNumberGenerator;
use App\Services\ReportService;
use App\Services\ResourcesService;
use App\Services\StoreSettingsService;
use App\Services\TrashService;
use App\Services\UserAdminService;
use App\Services\WalletService;
use App\Services\Contract\WalletServiceInterface;
use App\Infrastructure\Export\XlsxExporter;
use PDO;
use RuntimeException;

/**
 * Contenedor de inyección de dependencias de la aplicación.
 */
final class Container
{
    /** @var array<string, callable(self): mixed> */
    private array $factories = [];

    /** @var array<string, bool> */
    private array $shared = [];

    /** @var array<string, mixed> */
    private array $instances = [];

    public function set(string $id, callable $factory, bool $singleton = true): self
    {
        $this->factories[$id] = $factory;
        $this->shared[$id] = $singleton;
        unset($this->instances[$id]);

        return $this;
    }

    public function has(string $id): bool
    {
        return isset($this->factories[$id]) || array_key_exists($id, $this->instances);
    }

    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }
        if (!isset($this->factories[$id])) {
            throw new RuntimeException("Servicio no registrado en Container: {$id}");
        }

        $instance = ($this->factories[$id])($this);
        if ($this->shared[$id] ?? false) {
            $this->instances[$id] = $instance;
        }

        return $instance;
    }

    public static function bootstrap(?Config $config = null): self
    {
        $container = new self();

        $container->set(Config::class, static fn(): Config => $config ?? Config::fromEnv());
        $container->set(Request::class, static fn(): Request => Request::current(), false);
        $container->set(SessionInterface::class, static fn(): SessionInterface => new NativeSession());
        $container->set(PasswordHasherInterface::class, static fn(): PasswordHasherInterface => new PhpPasswordHasher());
        $container->set(RateLimiter::class, static fn(): RateLimiter => new RateLimiter());
        $container->set(RateLimiterInterface::class, static fn(self $c): RateLimiterInterface => $c->get(RateLimiter::class));
        $container->set(ClientContext::class, static fn(): ClientContext => ClientContext::fromRequest(Request::current()));
        $container->set(ExceptionHandler::class, static fn(): ExceptionHandler => new ExceptionHandler());
        $container->set(Router::class, static fn(self $c): Router => new Router($c), false);
        $container->set(Database::class, static fn(self $c): Database => new Database($c->get(Config::class)));
        $container->set(PDO::class, static fn(self $c): PDO => $c->get(Database::class)->pdo());

        $container->set(TransactionManager::class, static fn(self $c): TransactionManager => new TransactionManager($c->get(PDO::class)));
        $container->set(TransactionManagerInterface::class, static fn(self $c): TransactionManagerInterface => $c->get(TransactionManager::class));

        // Repositorios
        $container->set(ProductRepositoryInterface::class, static fn(self $c): PdoProductRepository => new PdoProductRepository($c->get(PDO::class)));
        $container->set(CategoryRepositoryInterface::class, static fn(self $c): PdoCategoryRepository => new PdoCategoryRepository($c->get(PDO::class)));
        $container->set(StoreSettingsRepositoryInterface::class, static fn(self $c): PdoStoreSettingsRepository => new PdoStoreSettingsRepository($c->get(PDO::class)));
        $container->set(CartRepositoryInterface::class, static fn(self $c): PdoCartRepository => new PdoCartRepository($c->get(PDO::class)));
        $container->set(OrderRepositoryInterface::class, static fn(self $c): PdoOrderRepository => new PdoOrderRepository($c->get(PDO::class)));
        $container->set(WalletRepositoryInterface::class, static fn(self $c): PdoWalletRepository => new PdoWalletRepository($c->get(PDO::class)));
        $container->set(UserRepositoryInterface::class, static fn(self $c): PdoUserRepository => new PdoUserRepository($c->get(PDO::class), $c->get(TransactionManager::class)));
        $container->set(PasswordResetTokenRepository::class, static fn(self $c): PasswordResetTokenRepository => new PasswordResetTokenRepository($c->get(PDO::class)));

        // Middlewares y guardas
        $container->set(CsrfMiddleware::class, static fn(self $c): CsrfMiddleware => new CsrfMiddleware($c->get(SessionInterface::class)));
        $container->set(SessionGuard::class, static fn(self $c): SessionGuard => new SessionGuard($c->get(UserRepositoryInterface::class), $c->get(SessionInterface::class)));
        $container->set(AuthMiddleware::class, static fn(self $c): AuthMiddleware => new AuthMiddleware($c->get(SessionGuard::class)));
        $container->set(AdminMiddleware::class, static fn(self $c): AdminMiddleware => new AdminMiddleware($c->get(SessionGuard::class)));
        $container->set(FeedbackRepository::class, static fn(self $c): FeedbackRepository => new FeedbackRepository($c->get(PDO::class)));
        $container->set(ReportRepository::class, static fn(self $c): ReportRepository => new ReportRepository($c->get(PDO::class)));

        $container->set(OrderNotificationRepositoryInterface::class, static fn(self $c): OrderNotificationRepositoryInterface => new PdoOrderNotificationRepository($c->get(PDO::class)));

        // Correo (infraestructura + plantillas)
        $container->set(MailConfig::class, static fn(self $c): MailConfig => MailConfig::fromConfig($c->get(Config::class)));
        $container->set(OrderMailTemplate::class, static fn(): OrderMailTemplate => new OrderMailTemplate());
        $container->set(PasswordResetMailTemplate::class, static fn(): PasswordResetMailTemplate => new PasswordResetMailTemplate());
        $container->set(MailerInterface::class, static function (self $c): MailerInterface {
            $mailConfig = $c->get(MailConfig::class);
            return $mailConfig->enabled ? new SmtpMailer($mailConfig) : new NullMailer(false);
        });

        // Servicios
        $container->set(MailerService::class, static fn(self $c): MailerService => new MailerService(
            $c->get(OrderNotificationRepositoryInterface::class),
            $c->get(MailerInterface::class),
            $c->get(Config::class),
            $c->get(OrderMailTemplate::class),
            $c->get(PasswordResetMailTemplate::class)
        ));
        $container->set(NotificationServiceInterface::class, static fn(self $c): NotificationServiceInterface => $c->get(MailerService::class));
        $container->set(OrderNotifierInterface::class, static fn(self $c): OrderNotifierInterface => $c->get(MailerService::class));
        $container->set(OrderStatusNotificationListener::class, static fn(self $c): OrderStatusNotificationListener => new OrderStatusNotificationListener($c->get(OrderNotifierInterface::class)));
        $container->set(EventDispatcherInterface::class, static function (self $c): EventDispatcherInterface {
            $dispatcher = new EventDispatcher();
            $dispatcher->listen(OrderStatusChanged::class, $c->get(OrderStatusNotificationListener::class));

            return $dispatcher;
        });
        $container->set(ReceiptNumberGenerator::class, static fn(): ReceiptNumberGenerator => new ReceiptNumberGenerator());
        $container->set(AuthService::class, static fn(self $c): AuthService => new AuthService(
            $c->get(UserRepositoryInterface::class),
            $c->get(PasswordHasherInterface::class),
            $c->get(SessionInterface::class),
            $c->get(RateLimiterInterface::class),
            $c->get(ClientContext::class),
            $c->get(SessionGuard::class)
        ));
        $container->set(PasswordResetService::class, static fn(self $c): PasswordResetService => new PasswordResetService(
            $c->get(UserRepositoryInterface::class),
            $c->get(PasswordResetTokenRepository::class),
            $c->get(PasswordHasherInterface::class),
            $c->get(NotificationServiceInterface::class),
            $c->get(TransactionManager::class),
            $c->get(Config::class),
            $c->get(RateLimiterInterface::class),
            $c->get(ClientContext::class)
        ));
        $container->set(ProfileService::class, static fn(self $c): ProfileService => new ProfileService(
            $c->get(UserRepositoryInterface::class),
            $c->get(PasswordHasherInterface::class),
            $c->get(SessionInterface::class)
        ));
        $container->set(UserAdminService::class, static fn(self $c): UserAdminService => new UserAdminService(
            $c->get(UserRepositoryInterface::class),
            $c->get(SessionInterface::class)
        ));
        $container->set(ProductService::class, static fn(self $c): ProductService => new ProductService(
            $c->get(ProductRepositoryInterface::class)
        ));
        $container->set(CategoryService::class, static fn(self $c): CategoryService => new CategoryService(
            $c->get(CategoryRepositoryInterface::class)
        ));
        $container->set(StoreSettingsService::class, static fn(self $c): StoreSettingsService => new StoreSettingsService(
            $c->get(StoreSettingsRepositoryInterface::class)
        ));
        $container->set(TrashService::class, static fn(self $c): TrashService => new TrashService([
            $c->get(ProductService::class),
            $c->get(CategoryService::class),
            $c->get(UserAdminService::class),
        ]));
        $container->set(WalletService::class, static fn(self $c): WalletService => new WalletService(
            $c->get(WalletRepositoryInterface::class),
            $c->get(TransactionManagerInterface::class),
            $c->get(ReceiptNumberGenerator::class)
        ));
        $container->set(WalletServiceInterface::class, static fn(self $c): WalletServiceInterface => $c->get(WalletService::class));
        $container->set(CartService::class, static fn(self $c): CartService => new CartService(
            $c->get(CartRepositoryInterface::class)
        ));
        $container->set(OrderService::class, static fn(self $c): OrderService => new OrderService(
            $c->get(OrderRepositoryInterface::class),
            $c->get(CartRepositoryInterface::class),
            $c->get(TransactionManagerInterface::class),
            $c->get(WalletServiceInterface::class),
            $c->get(EventDispatcherInterface::class)
        ));
        $container->set(GeoProviderInterface::class, static fn(): GeoProviderInterface => new NominatimGeoProvider());
        $container->set(ImageStorageInterface::class, static fn(): ImageStorageInterface => new LocalImageStorage());
        $container->set(FeedbackService::class, static fn(self $c): FeedbackService => new FeedbackService($c->get(FeedbackRepository::class)));
        $container->set(ResourcesService::class, static fn(): ResourcesService => new ResourcesService());
        $container->set(ExporterInterface::class, static fn(): ExporterInterface => new XlsxExporter());
        $container->set(ReportRegistry::class, static function (self $c): ReportRegistry {
            $repo = $c->get(ReportRepository::class);

            return new ReportRegistry([
                new DeliveredOrdersReport($repo),
                new PendingOrdersReport($repo),
                new ShippedOrdersReport($repo),
                new UsersWithOrdersReport($repo),
                new UsersWithoutOrdersReport($repo),
                new TopAndBottomProductsReport($repo),
            ]);
        });
        $container->set(ReportService::class, static fn(self $c): ReportService => new ReportService(
            $c->get(ReportRegistry::class),
            $c->get(ExporterInterface::class)
        ));

        // Controladores
        $container->set(AuthController::class, static fn(self $c): AuthController => new AuthController($c->get(AuthService::class), $c->get(PasswordResetService::class), $c->get(CsrfMiddleware::class)));
        $container->set(ProfileController::class, static fn(self $c): ProfileController => new ProfileController($c->get(AuthService::class), $c->get(ProfileService::class)));
        $container->set(UserAdminController::class, static fn(self $c): UserAdminController => new UserAdminController($c->get(AuthService::class), $c->get(UserAdminService::class)));
        $container->set(CatalogController::class, static fn(self $c): CatalogController => new CatalogController($c->get(ProductService::class), $c->get(CategoryService::class)));
        $container->set(ProductAdminController::class, static fn(self $c): ProductAdminController => new ProductAdminController($c->get(ProductService::class), $c->get(AuthService::class)));
        $container->set(CategoryAdminController::class, static fn(self $c): CategoryAdminController => new CategoryAdminController($c->get(CategoryService::class), $c->get(AuthService::class)));
        $container->set(StoreController::class, static fn(self $c): StoreController => new StoreController($c->get(StoreSettingsService::class), $c->get(AuthService::class)));
        $container->set(CartController::class, static fn(self $c): CartController => new CartController($c->get(CartService::class), $c->get(AuthService::class)));
        $container->set(OrderController::class, static fn(self $c): OrderController => new OrderController($c->get(OrderService::class), $c->get(AuthService::class)));
        $container->set(WalletController::class, static fn(self $c): WalletController => new WalletController($c->get(WalletService::class), $c->get(AuthService::class)));
        $container->set(ReportController::class, static fn(self $c): ReportController => new ReportController($c->get(ReportService::class), $c->get(AuthService::class)));
        $container->set(FeedbackController::class, static fn(self $c): FeedbackController => new FeedbackController($c->get(FeedbackService::class), $c->get(AuthService::class)));
        $container->set(ResourceController::class, static fn(self $c): ResourceController => new ResourceController($c->get(ResourcesService::class)));
        $container->set(CsrfController::class, static fn(self $c): CsrfController => new CsrfController($c->get(CsrfMiddleware::class)));
        $container->set(GeoController::class, static fn(self $c): GeoController => new GeoController($c->get(GeoProviderInterface::class)));
        $container->set(TrashController::class, static fn(self $c): TrashController => new TrashController($c->get(TrashService::class)));
        $container->set(UploadController::class, static fn(self $c): UploadController => new UploadController($c->get(ImageStorageInterface::class)));
        $container->set(HealthController::class, static fn(): HealthController => new HealthController());

        return $container;
    }
}
