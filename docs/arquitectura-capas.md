# Arquitectura en Capas — TechnoStore (POO)

Este documento describe la arquitectura final en capas de **TechnoStore**, aplicada en la rama `dev` bajo PSR-4 (`App\` → `backend/src/`) y `declare(strict_types=1);` al 100%.

## Diagrama de capas y flujo de dependencias

```mermaid
flowchart TD
    subgraph FE["Capa de Presentación (frontend/)"]
        UI["Vistas HTML/CSS (index.html, reset-password.php)"]
        JS["Módulos ES6 (core/, services/, stores/, views/)"]
    end

    subgraph HTTP["Capa HTTP / Entrada (backend/endpoints/ + Core/)"]
        EP["Entrypoints delgados (api, feedback, reporte, resources, health)"]
        KER["Kernel + Request + Router DI + ExceptionHandler"]
        MW["Middlewares (MethodGuard, CsrfMiddleware, AuthMiddleware, AdminMiddleware, SessionGuard)"]
        CTRL["Controllers (19 controladores delgados)"]
        REQ["Http/Request (FormRequests + ImageUrlValidator)"]
    end

    subgraph APP["Capa de Aplicación (backend/src/Services/ + Report/)"]
        SRV["Servicios de aplicación (Auth, Order, Cart, Wallet, Product, Category, Store, Mailer, Trash, Feedback, Report)"]
        CTR["Services/Contract (Interfaces de negocio e infraestructura)"]
        REP["Report/ (ReportRegistry + 6 estrategias de reporte .xlsx)"]
    end

    subgraph DOM["Capa de Dominio (backend/src/Domain/)"]
        ENT["Entity (User, Product, Category, Order, OrderItem, Wallet, StoreSettings)"]
        VO["ValueObject (Email, Money, Address)"]
        ENU["Enum (Role, OrderStatus, PaymentMethod, TransactionType)"]
        EVT["Event (OrderStatusChanged, EventDispatcher)"]
        EXC["Exception (DomainException, Validation, Forbidden, NotFound, Conflict, InsufficientFunds)"]
    end

    subgraph INFRA["Capa de Persistencia e Infraestructura"]
        RCTR["Repository/Contract (9 interfaces)"]
        RPDO["Repository/Pdo (BaseRepository, TransactionManager, 11 repositorios PDO)"]
        MAIL["Infrastructure/Mail (MailerInterface, SmtpMailer, NullMailer, ArrayMailer, Templates)"]
        OTR["Infrastructure/ (Export/XlsxExporter, Storage/LocalImageStorage, Geo/NominatimGeoProvider, Security/PhpPasswordHasher)"]
        DB[("MySQL + SMTP + Disco")]
    end

    UI --> JS
    JS --> EP
    EP --> KER
    KER --> MW --> CTRL
    CTRL --> REQ
    CTRL --> SRV
    SRV --> CTR
    SRV --> REP
    SRV --> DOM
    SRV --> RCTR
    RPDO -. implementa .-> RCTR
    MAIL -. implementa .-> CTR
    OTR -. implementa .-> CTR
    RPDO --> DB
    MAIL --> DB
    OTR --> DB
```

## Responsabilidad por directorio (`backend/src/`)

| Directorio | Responsabilidad |
|---|---|
| `Core/` y `Core/Middleware/` | `Kernel`, `Container`, `Router`, `Request`, `Response`, `ClientContext`, `NativeSession`, `RateLimiterInterface`, `ExceptionHandler` y guardas HTTP. |
| `Controllers/` | Controladores delgados tipados con `Request`, resueltos por el `Router` vía `Container`. |
| `Http/Request/` | FormRequests (`ProductRequest`, `CategoryRequest`, `CheckoutRequest`, `ProfileRequest`, `StoreSettingsRequest`) y `ImageUrlValidator`. |
| `Services/` | Casos de uso puros sin acceso directo a `PDO`, `Request::current()` ni `Response`. |
| `Services/Contract/` | Interfaces de aplicación y puertos hacia infraestructura (`NotificationServiceInterface`, `OrderNotifierInterface`, `WalletServiceInterface`, `ExporterInterface`, `GeoProviderInterface`, `ImageStorageInterface`, `PasswordHasherInterface`). |
| `Domain/` | Entidades, Value Objects, Enums, Eventos y Excepciones de dominio sin dependencias externas. |
| `Report/` | Patrón Strategy (`ReportInterface`, `ReportRegistry` y reportes `.xlsx`). |
| `Repository/Contract/` y `Repository/Pdo/` | Contratos de datos y sus implementaciones PDO con sentencias preparadas y `TransactionManager`. |
| `Infrastructure/` | Adaptadores externos: `Mail/`, `Export/`, `Storage/`, `Geo/` y `Security/`. |
