# LibroLibre · Back end (API Laravel)

API REST de LibroLibre construida con **Laravel 13**, **Sanctum** (tokens), **Scramble** (documentación OpenAPI) y **PostgreSQL 18**. En local se trabaja con PHP y PostgreSQL instalados en tu equipo.

## Requisitos

| Herramienta | Versión | Para qué |
|---|---|---|
| PHP | ≥ 8.4 con la extensión `pdo_pgsql` | Ejecutar Laravel |
| Composer | 2.x | Instalar dependencias |
| PostgreSQL | 18 | Base de datos local (desarrollo y tests) |
| Git | cualquiera reciente | Clonar el repositorio |

## Bases de datos: local y Neon

> ⚠️ **Para trabajar, usa siempre tu PostgreSQL local.** Neon (`dev` y `production`) es la base de datos de los entornos desplegados, no la de tu rama.

| Base de datos | Dónde | Para qué |
|---|---|---|
| `librolibre` | Tu equipo (`127.0.0.1`) | Desarrollo: `php artisan serve`, `migrate:fresh --seed` |
| `testing` | Tu equipo (`127.0.0.1`) | `php artisan test` (los tests la vacían cada vez) |
| Neon `dev` | Neon | Entorno de desarrollo desplegado. Solo se migra desde `develop` |
| Neon `production` | Neon | Producción (Heroku la migra en cada despliegue) |

Reglas:
- **Nunca** pongas los datos de conexión de Neon en `.env` ni en `.env.testing` para trabajar en una rama.
- **Nunca** ejecutes `migrate:fresh`, `migrate:reset`, `migrate:rollback` ni `db:wipe` contra Neon: borran datos.
- Una migración que ya se ha ejecutado en Neon **no se cambia, no se renombra y no se borra**: se crea una migración nueva.
- El esquema de la base de datos son las **migraciones** (`database/migrations`); no se cambian tablas a mano en Neon.

## Instalación (primera vez)

Todos los comandos se ejecutan desde la carpeta `backend/`.

```bash
git clone https://github.com/librolibre/librolibre.git
cd librolibre/backend
cp .env.example .env
cp .env.testing.example .env.testing
composer install
```

Crea las dos bases de datos locales:

```bash
createdb librolibre
createdb testing
```

Edita `.env` y `.env.testing`: pon tu usuario de PostgreSQL en `DB_USERNAME` (y `DB_PASSWORD` si tiene). Después:

```bash
php artisan key:generate
php artisan key:generate --env=testing
php artisan migrate --seed
php artisan test
```

### Comprobar que funciona

```bash
php artisan serve
```

| URL | Resultado esperado |
|---|---|
| http://localhost:8000/api/health | `{"status":"ok"}` |
| http://localhost:8000/docs/api | Documentación de la API (Scramble) |

## Uso diario

```bash
php artisan serve                 # arrancar la API en http://localhost:8000
php artisan test                  # tests
vendor/bin/phpstan analyse        # análisis estático (Larastan), lo mismo que comprueba la CI
php artisan migrate:fresh --seed  # rehacer la base de datos LOCAL desde cero
```

## Análisis estático: Larastan (#118)

Larastan (PHPStan para Laravel) lee el código sin ejecutarlo y encuentra errores que los tests no ven si
ninguno pasa por esa línea: un método que no existe, una variable sin definir, un argumento del tipo
equivocado… La CI lo ejecuta en cada PR (job «Backend (Laravel)») y falla si encuentra alguno.

```bash
composer install                                   # la primera vez, o si cambió composer.lock
vendor/bin/phpstan analyse --memory-limit=1G       # sin errores = OK
```

- **Configuración:** `phpstan.neon` (carpetas `app/`, `routes/` y `database/`, nivel 5 de 0 a 10).
- **Baseline:** `phpstan-baseline.neon` tiene los errores que ya existían y que son falsos positivos (código
  correcto que Larastan no sabe interpretar). Se ignoran para que solo se revise el código nuevo. Si arreglas
  uno, o si hay que añadir otro falso positivo, regenérala con
  `vendor/bin/phpstan analyse --memory-limit=1G --generate-baseline` y revisa el cambio antes de subirlo.
- **Relaciones de los modelos:** cada relación lleva su tipo, por ejemplo `/** @return BelongsTo<User, $this> */`.
  Así Larastan sabe que `$book->user` es un `User`. Si no, cree que es un `Model` cualquiera y da errores falsos
  en todo lo que lo usa. Al crear una relación nueva, añade esa línea.

## Datos de prueba (#14)

Unos 20 usuarios (2 administradores, 2 suspendidos, algunos bloqueos) y unos 40 libros reales con portada,
para que el front end y la demo tengan algo que enseñar. Los datos están en `database/seeders/demo/`.

```bash
php artisan db:seed --class=DemoSeeder          # cargarlos (o actualizarlos; no duplica nada)
php artisan demo:token ane@demo.librolibre.test # un token para actuar como ese usuario
php artisan demo:clear                          # borrarlos todos (pide confirmación)
```

- **Van a la base de datos a la que apunte tu `.env`.** Si apunta a Neon, los ve todo el equipo.
- **Todo dato de prueba está marcado:** email `@demo.librolibre.test` y `google_id` `demo-…`. No se puede entrar
  con Google como ellos: para probar como administrador, como usuario suspendido, etc., usa `demo:token` y pega
  el token en el panel de `tools/fake-front`, en Swagger (`/docs/api`) o en Angular.
- `demo:token` solo funciona con usuarios de prueba; nunca con una cuenta real.
- **Ni el seeder ni `demo:clear` tocan usuarios reales.** Antes de publicar la aplicación, hay que ejecutar
  `demo:clear` en la base de datos de producción (#80).
- Usuarios: `laura` e `iker` (admin); `ane`, `mikel`, `nerea`, `jon`, `maria`, `amaia`, `unai`, `maite`, `asier`,
  `carlos`, `pablo`, `leire`, `gorka`, `irati`, `xabier`, `itziar`; `lucia` y `sergio` (suspendidos). El email es
  `<nombre>@demo.librolibre.test`.

## Fotos: disco local y bucket

Las fotos (perfil y libros) se guardan en el disco que diga `PHOTOS_DISK`. El código no cambia; solo el `.env`.

| Entorno | `PHOTOS_DISK` | Dónde quedan las fotos |
|---|---|---|
| Tu equipo | `public` | `storage/app/public` (hace falta `php artisan storage:link` una vez) |
| Desplegado (`dev` y `production`) | `s3` | Bucket `librolibre-photos` de Neon Object Storage, uno por rama de Neon |

- **En local no hace falta ninguna clave:** deja `PHOTOS_DISK=public`, como en `.env.example`.
- Los buckets van con las ramas de Neon: la rama `dev` tiene su bucket y `production` el suyo. Cada uno tiene su
  propia clave (`librolibre-dev` y `librolibre-api`, en *Settings → Credentials* de Neon). **Las claves no se comparten
  ni se suben al repositorio:** solo van en la configuración del entorno desplegado.
- Variables del entorno desplegado (los valores salen de la consola de Neon; ojo, Neon las llama
  `AWS_ENDPOINT_URL_S3` y `AWS_REGION`, y Laravel lee `AWS_ENDPOINT` y `AWS_DEFAULT_REGION`):

  ```env
  PHOTOS_DISK=s3
  AWS_ACCESS_KEY_ID=nak_live_...
  AWS_SECRET_ACCESS_KEY=nsk_live_...
  AWS_DEFAULT_REGION=eu-central-1
  AWS_BUCKET=librolibre-photos
  AWS_ENDPOINT=https://<id-de-la-rama>.storage.c-7.eu-central-1.aws.neon.tech
  AWS_URL=https://<id-de-la-rama>.storage.c-7.eu-central-1.aws.neon.tech/librolibre-photos
  AWS_USE_PATH_STYLE_ENDPOINT=true
  ```

- El bucket es `public_read`: cualquiera puede ver una foto con su URL, pero solo la API puede subir y borrar.
  No se usa `visibility: public` en el código (Neon responde `501`).
- Las claves caducan el **25 de mayo de 2027**: hay que rotarlas antes en la consola de Neon.
- Los tests no usan el bucket (simulan el disco con `Storage::fake`), así que CI no necesita claves.

## Administradores (#32)

El rol **no se puede cambiar desde la API**: solo con este comando, en el servidor (o con tu `.env` apuntando a
la base de datos que toque).

```bash
php artisan user:role alguien@ikaslea.birt.eus admin   # hacerla administradora
php artisan user:role alguien@ikaslea.birt.eus user    # quitarle el rol
```

- La persona tiene que haber **entrado con Google al menos una vez** (si no, su cuenta no existe todavía).
- No se puede quitar el rol al **último administrador**.
- Un administrador no se puede suspender: para probar como usuario suspendido, usa los datos de prueba (`demo:token`).

## Notas por sistema operativo

### macOS
```bash
brew install php composer postgresql@18
brew services start postgresql@18
echo 'export PATH="/opt/homebrew/opt/postgresql@18/bin:$PATH"' >> ~/.zshrc
```
Con Homebrew, el usuario de PostgreSQL es tu usuario de macOS y no tiene contraseña.

### Ubuntu
- Instala PHP 8.4+ con `php-pgsql`, Composer y PostgreSQL 18 (repositorio oficial de PostgreSQL).
- Crea un usuario de PostgreSQL con tu nombre de usuario: `sudo -u postgres createuser --superuser $USER`.

### Windows 10 / 11 (WSL2 obligatorio)
- Instala WSL2 con Ubuntu (`wsl --install` en PowerShell como administrador) y sigue los pasos de Ubuntu **dentro de WSL**.
- **Clona el repositorio dentro de WSL** (por ejemplo en `~/proyectos`), **no** en `C:\` ni en `/mnt/c/...`.

## Problemas frecuentes

- **`could not find driver`**: falta la extensión `pdo_pgsql` de PHP. Comprueba con `php -m | grep pgsql`.
- **`database "librolibre" does not exist`**: falta `createdb librolibre` (o `createdb testing` para los tests).
- **`No application encryption key has been specified`** en los tests: falta `php artisan key:generate --env=testing`.
- **`relation "…" already exists`** al migrar en local: tu base de datos tiene tablas de una versión anterior. Ejecuta `php artisan migrate:fresh --seed` (solo en local).

## Notas

- **Nunca subas `.env` ni `.env.testing`** ni cadenas de conexión de Neon. Los ficheros `.example` solo tienen valores de ejemplo.
- Los tests usan la base de datos local `testing`; `phpunit.xml` lo fuerza aunque `.env` apunte a otra.
