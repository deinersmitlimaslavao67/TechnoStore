
<p align="center">
  <img src="frontend/assets/img/banner/banner.png" alt="TechnoStore Banner" width="100%">
</p>

<p align="center">
  <img src="frontend/assets/img/logo/logo.png" alt="TechnoStore Logo" width="120">
</p>

# TechnoStore 🚀

<p align="center">
  <b>Plataforma de comercio electrónico y gestión de catálogo digital desarrollada en PHP.</b>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.1-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP Version">
  <img src="https://img.shields.io/badge/Database-MySQL-4479A1?style=flat-square&logo=mysql&logoColor=white" alt="MySQL">
  <img src="https://img.shields.io/badge/Dependencies-Composer-885630?style=flat-square&logo=composer&logoColor=white" alt="Composer">
  <img src="https://img.shields.io/badge/Status-Activo-success?style=flat-square" alt="Status">
</p>

---

## 📋 Descripción del Proyecto

**TechnoStore** es una solución web integral diseñada para la gestión de productos tecnológicos, inventarios, procesamiento de correos electrónicos mediante PHPMailer, generación de reportes avanzados y exportación de datos a hojas de cálculo. Cuenta con una arquitectura modular limpia y soporte para bases de datos relacionales.

---

## 📂 Estructura del Repositorio

El proyecto mantiene una raíz limpia con únicamente `index.php` como punto de entrada público (junto a los manifiestos estándar de Composer/npm y `README.md`).

* **`backend/`**: API REST en arquitectura POO (`backend/src/`), endpoints delgados (`api.php`, `routes.php`, `reporte.php`, `feedback.php`, `resources.php`, `health.php`), configuración y migraciones SQL (`backend/database/migrations/`).
* **`frontend/`**: Interfaz web (`index.html`, `reset-password.php`), features y recursos estáticos en `frontend/assets/` (`css/`, `js/`, `img/logo/`, `img/banner/`).
* **`bin/`**: Scripts CLI de mantenimiento (incluyendo el ejecutor de migraciones `bin/migrate.php`).
* **`tests/`**: Pruebas automatizadas de backend (`tests/backend/`, `tests/phpunit/`) y frontend (`tests/frontend/`).
* **`tools/`**: Configuraciones de calidad y análisis estático (`phpunit.xml`, `phpstan.neon`, `phpstan-baseline.neon`, `eslint.config.js`).
* **`docs/`**: Anexos, evaluaciones, documentos de calidad, ADR y video del proyecto. El SRS está en `docs/Anexos/SRS/` y el modelo entidad-relación en `docs/Anexos/MER/`.
* **`vendor/`**: Dependencias externas gestionadas mediante Composer (incluyendo PHPMailer).

### Arquitectura en Capas POO (`backend/src/`, namespace `App\`)
Consulta el diagrama completo en [docs/arquitectura-capas.md](docs/arquitectura-capas.md):
* **`Core/` y `Core/Middleware/`**: `Kernel`, `Config`, `Container`, `Database`, `Request`, `Response`, `ClientContext`, `Router` (resolución DI), `ExceptionHandler`, `SessionInterface`/`NativeSession`, `RateLimiterInterface`/`RateLimiter`/`NullRateLimiter` y middlewares (`MethodGuard`, `CsrfMiddleware`, `AuthMiddleware`, `AdminMiddleware`, `SessionGuard`).
* **`Controllers/` y `Http/Request/`**: Controladores delgados tipados con `Request`, FormRequests (`ProductRequest`, `CategoryRequest`, `CheckoutRequest`, `ProfileRequest`, `StoreSettingsRequest`) e `ImageUrlValidator`.
* **`Domain/`**: Enums PHP 8.1 (`Role`, `OrderStatus`, `PaymentMethod`, `TransactionType`), entidades (`User`, `Product`, `Category`, `Order`, `OrderItem`, `Wallet`, `StoreSettings`), value objects (`Email`, `Money`, `Address`), eventos (`OrderStatusChanged`) y excepciones de dominio.
* **`Services/` y `Services/Contract/`**: Casos de uso puros con inyección de dependencias explícita (sin `PDO`, `Request::current()` ni `Response`) y contratos de servicio.
* **`Report/`**: Patrón Strategy (`ReportInterface`, `ReportRegistry` y reportes `.xlsx`).
* **`Repository/` (`Contract/` + `Pdo/`) e `Infrastructure/` (`Mail/`, `Export/`, `Storage/`, `Geo/`, `Security/`)**: Implementaciones desacopladas detrás de interfaces.

---

## ⚙️ Requisitos del Sistema

Antes de iniciar, asegúrate de contar con lo siguiente:

* Servidor web local (como Apache o Nginx) con **PHP >= 8.1**.
* **MySQL** o MariaDB.
* **Composer** instalado para la gestión de dependencias.

---

## 🔧 Instalación y Configuración

1. **Clonar el repositorio e instalar dependencias:**
   ```bash
   git clone https://github.com/deinersmitlimaslavao67/TechnoStore.git
   cd TechnoStore
   composer install
   ```

2. **Crear la base de datos y ejecutar migraciones:** inicia Apache y MySQL en XAMPP, abre `http://localhost/phpmyadmin` e importa `backend/database/bdcatalogo.sql`. Luego ejecuta las migraciones versionadas:
   ```bash
   php bin/migrate.php
   ```
   *(Si usas usuarios de ejemplo en desarrollo local, actualiza sus contraseñas con `php backend/database/dev_seed_passwords.php` si está presente o regístrate desde la tienda).*

3. **Opción alternativa con Docker Compose:**
   ```bash
   docker compose up -d --build
   docker compose exec backend php bin/migrate.php
   ```

4. **Configurar variables de entorno:** revisa [`.env.example`](.env.example). Por defecto se usan `127.0.0.1:3306`, la base `catalogo_ecommerce`, el usuario `root` y contraseña vacía (valores estándar de XAMPP). Si tu instalación usa otros valores o deseas activar correo SMTP, defínelos con `SetEnv` en `.htaccess` (ignorado en Git) o en el entorno del servidor.

5. **Abrir la tienda:** visita `http://localhost/TechnoStore/` (o `http://localhost:8080/` con Docker).

## 🧪 Pruebas, Calidad y Flujo de Ramas

* **Pruebas backend unificadas (PHPUnit):** `composer test` (`vendor/bin/phpunit -c tools/phpunit.xml`)
* **Análisis estático (PHPStan nivel 7):** `composer stan` (`vendor/bin/phpstan analyse -c tools/phpstan.neon --no-progress`)
* **Sintaxis PHP:** `composer lint`
* **Lint y pruebas frontend:** `npm ci && npm run lint && npm test`
* **CI (GitHub Actions):** cada Push o Pull Request hacia `dev` o `main` ejecuta `.github/workflows/ci.yml` (`composer validate`, `php -l`, PHPUnit con reporte JUnit, PHPStan nivel 7, `composer audit`, ESLint, Vitest y `npm audit --omit=dev`).
* **Convención de ramas:** todo desarrollo parte de `dev` actualizado y se integra mediante Pull Request hacia `dev` usando `.github/PULL_REQUEST_TEMPLATE.md`; únicamente el líder técnico integra `dev → main`.

## 📎 Recursos y anexos

El botón **Ver anexos y video** del pie de página consulta el catálogo del servidor cada vez que se abre. Para agregar documentos, copia un archivo directamente en la carpeta de su categoría:

* SRS: `docs/Anexos/SRS/`.
* Modelo entidad-relación: `docs/Anexos/MER/`.
* PAC: `docs/PAC/`.
* Herramientas de calidad: `docs/Herramientas de calidad/`.
* Manual de usuario: `docs/Anexos/Manuales/Usuario/`.
* Manual técnico: `docs/Anexos/Manuales/Tecnico/`.

Se listan archivos PDF, Draw.io, documentos de Office/OpenDocument, hojas de cálculo, presentaciones, CSV e imágenes JPG, PNG, GIF y WEBP. Los PDF e imágenes tienen vista previa; los diagramas Draw.io se muestran de forma interactiva y los otros tipos se ofrecen como enlace. No se publica el script de base de datos en el visor.
