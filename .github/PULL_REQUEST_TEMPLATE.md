## Resumen del cambio
- Issue relacionado: #___
- Módulo / Fase del plan POO: ___
- Rama origen → destino: `refactor/...` → `dev`

## Convenciones de ramas y revisión
- Todo trabajo parte de `dev` actualizado (`git pull origin dev`) y regresa mediante Pull Request hacia **`dev`** (nunca directo a `main`).
- Nomenclatura de ramas: `refactor/issue-NN-descripcion-corta`, `feat/...`, `fix/...` o `chore/...`.
- Un PR corresponde a un único issue; no mezclar cambios de configuración local (ej. puertos locales o secretos en `.htaccess`).

## Verificación POO y calidad
- [ ] Sin métodos `static` nuevos para reglas de negocio.
- [ ] Ningún servicio o repositorio accede a `$_GET`, `$_POST`, `$_SESSION`, `Response` ni `exit`.
- [ ] Dependencias inyectadas por constructor y tipadas contra interfaces.
- [ ] Errores de negocio lanzados como excepciones de dominio (`App\Domain\Exception\*`).
- [ ] Roles, estados y métodos de pago usan enums (`App\Domain\Enum\*`, sin cadenas mágicas).
- [ ] Acciones con cambio de estado restringidas a `POST` y protegidas con CSRF.
- [ ] `declare(strict_types=1);` presente en los archivos PHP nuevos o modificados.
- [ ] Pruebas unitarias/integración agregadas o actualizadas (`tests/backend/` / `tests/frontend/`).
- [ ] CI en verde: `composer validate`, `php -l`, PHPStan, PHPUnit y ESLint.

## Impacto en base de datos y compatibilidad
- [ ] Incluye migración versionada en `backend/database/migrations/` (si aplica).
- [ ] Verificada compatibilidad con el frontend (`ApiClient` y vistas afectadas).
