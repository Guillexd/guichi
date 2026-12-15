# Guichi · Cocina & Café

Guichi es una aplicación web en español para operar un restaurante desde una sola pantalla: organiza mesas y comandas, coordina cocina y salón, registra cobros y controla inventario y sueldos. Está pensada para computadoras, tablets y teléfonos, y se puede instalar como PWA.

## Stack

| Área | Tecnología |
| --- | --- |
| Backend | PHP 8.3+, Laravel 13, API `/api/v1` con sesiones y roles de Spatie Laravel Permission |
| Frontend | Vue 3, JavaScript y TypeScript, Vite 8, Tailwind CSS 4, Reka UI y Lucide |
| Base de datos | MySQL 8.4 para operación; SQLite en memoria para las pruebas |
| Tiempo real | Laravel Reverb y Echo sobre un canal privado WebSocket |
| Documentos y entregas | Dompdf, SMTP y un servicio HTTP de WhatsApp opcional; colas de Laravel |
| PWA | Manifiesto, iconos de instalación y service worker con pantalla sin conexión |

La moneda es el sol peruano (**PEN**); los montos se guardan en céntimos. La zona horaria predeterminada es `America/Lima`.

## Funcionalidades

| Área | Qué puedes hacer |
| --- | --- |
| **Salón** | Abrir cuentas, agrupar o separar mesas, registrar y editar comandas pendientes, confirmar entregas y enviar cuentas a Caja. Administración puede crear mesas, cambiar número, plazas y zona, y suspender o archivar las mesas libres. Se pueden eliminar mesas libres que no tengan historial registrado. |
| **Cocina** | Cada cocinero elige una comanda en **Disponibles** y la gestiona en **Mis comandas**. Una comanda tiene un responsable a la vez; puede marcarla lista o dejarla disponible para que otra persona continúe. |
| **Caja** | Abrir y cerrar turnos con arqueo, cobrar cuentas, registrar abonos y distribuir pagos entre efectivo, Yape, Plin y otras billeteras. Consultar ventas, cierres y movimientos. Administración puede corregir movimientos manuales del turno abierto y consultar el historial de cambios. |
| **Insumos y carta** | Registrar entradas, salidas y ajustes de stock; gestionar productos, recetas y categorías; retirar insumos o platos temporalmente y conservar su historial. Las comandas reservan insumos según la receta. |
| **Equipo** | Gestionar cuentas, permisos y horarios de tiempo libre. Consultar vencimientos, pagar sueldos con descuento manual opcional y buscar en el historial. Las bajas bloquean el acceso y conservan los registros del empleado. |
| **Notas de venta** | Generar PDF para rollos de 58 u 80 mm, A6, A5, A4 o Carta. Compartir por correo o mediante un servicio de WhatsApp configurado. La nota es un documento interno, no un comprobante fiscal electrónico. |

Los perfiles son **Salón**, **Cocina**, **Gerencia** y **Administración**. Por ejemplo, el mesero puede gestionar mesas y comandas, cada cocinero toma las suyas, Gerencia opera Caja y consulta Equipo, y Administración también gestiona el catálogo y las cuentas de usuario.

### Recorrido de una venta

1. En **Salón**, abre una mesa y registra la comanda. Si falta stock para alguna porción, Guichi rechaza la operación sin descontar existencias parcialmente.
2. En **Cocina**, un cocinero toma la comanda y la marca lista al terminar. Salón recibe el aviso y confirma la entrega.
3. Cuando todas las comandas están servidas o anuladas, envía la cuenta a Caja. En **Caja → Cuentas por cobrar**, revisa el consumo y registra un abono o cobra el saldo. La cuenta pendiente permanece en Caja hasta liquidarla, y el cobro completo libera las mesas asociadas.

Para corregir una unión de mesas, abre la mesa que quieres retirar y selecciona **Separar mesa**. Revisa a qué cuenta va cada comanda. Esta opción está disponible antes de registrar abonos o enviar la cuenta a Caja.

### Tiempo real y PWA

Reverb avisa por WebSocket qué área cambió. El cliente agrupa avisos consecutivos y consulta únicamente las secciones afectadas; no hay sondeo HTTP periódico. **En vivo** indica que el canal está conectado. Si se pierde la conexión, aparece **Sin tiempo real**, puedes actualizar manualmente y la reconexión sincroniza la pantalla.

Para instalar Guichi, usa **Instalar Guichi** en Chrome o Edge, o **Compartir → Añadir a pantalla de inicio** en Safari de iPhone o iPad. La instalación requiere HTTPS, salvo en `localhost`. El service worker ofrece una pantalla para recuperar la conexión; el estado del restaurante y las operaciones de cobro, cocina y salón requieren acceso al servidor.

## Instalación local

Requisitos: PHP 8.3+ con las extensiones de Laravel, Dompdf y `pdo_mysql`; Composer 2; MySQL 8.4; y Node.js 22.22+ con npm. Para las pruebas de PHP habilita también `pdo_sqlite`.

```sh
git clone https://github.com/Guillexd/guichi.git
cd guichi
composer install
cp .env.example .env
php artisan key:generate
```

En PowerShell, usa `Copy-Item .env.example .env` en lugar de `cp`. Crea una base MySQL vacía y configura `DB_HOST`, `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD` en `.env`. Completa la instalación:

```sh
php artisan reverb:install --no-interaction
php artisan migrate --seed
npm ci
npm run build
composer run dev
```

Abre `http://localhost:8000`. `composer run dev` inicia el servidor web, Vite, Reverb y el proceso para la cola. Si Laragon ya sirve la aplicación, apunta su raíz web a `public/` y ejecuta Reverb en una terminal aparte con `php artisan reverb:start --host=127.0.0.1 --port=8080`.

El seeder crea cuentas y datos de demostración para desarrollo local. En la pantalla de inicio hay accesos directos para probar cada rol. Usa perfiles del navegador independientes para probar varios roles al mismo tiempo.

## Despliegue recomendado

Una configuración de referencia es **Linux + Nginx + PHP-FPM**, con MySQL persistente y dos procesos supervisados: **Reverb** y **el worker de colas**. Publica la sede en un dominio HTTPS y configura Nginx para servir únicamente el directorio `public/`, con las rutas de Laravel enviadas a `index.php`. El usuario que ejecuta PHP necesita escritura en `storage/` y `bootstrap/cache/`.

### 1. Configuración de producción

Gestiona credenciales por entorno y usa `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://guichi.example.com` y `SESSION_SECURE_COOKIE=true`. Para la primera instalación, configura una base MySQL y genera `APP_KEY` una vez; conserva esa clave en actualizaciones posteriores. `RESTAURANT_BRANCH` define el nombre de la sede en las notas.

Guichi puede usar MySQL también para `SESSION_DRIVER=database`, `CACHE_STORE=database` y `QUEUE_CONNECTION=database`. Configura SMTP (`MAIL_MAILER=smtp` y los parámetros `MAIL_*`) si enviarás notas por correo. Para WhatsApp, define `WHATSAPP_ENDPOINT` con una URL HTTPS y, si tu servicio lo requiere, `WHATSAPP_TOKEN`. Este servicio recibe el destinatario y un enlace firmado con 24 horas de vigencia; el estado **En cola** solo confirma que se programó el envío. Consulta los fallos con `php artisan queue:failed`.

### 2. Reverb y WebSockets seguros

Usa claves de Reverb propias de la sede. En este ejemplo Laravel publica eventos en Reverb por el puerto local `8080`, y el navegador abre el WebSocket seguro por el dominio público:

```dotenv
BROADCAST_CONNECTION=reverb
REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8080
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http
VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST=guichi.example.com
VITE_REVERB_PORT=443
VITE_REVERB_SCHEME=https
```

Configura Nginx para reenviar `/app/` a `http://127.0.0.1:8080` con HTTP/1.1 y las cabeceras `Upgrade` y `Connection` de WebSocket. La autorización `/broadcasting/auth` debe seguir llegando a Laravel. Limita `allowed_origins` en `config/reverb.php` al dominio autorizado. Configura `VITE_REVERB_*` **antes** de compilar: Vite incrusta estos valores en los recursos del navegador.

Mantén activos estos comandos con systemd, Supervisor o el gestor de procesos de tu proveedor:

```sh
php artisan reverb:start --host=127.0.0.1 --port=8080
php artisan queue:work --tries=3 --timeout=60
```

### 3. Publicación y puesta en marcha

Con el entorno ya configurado, prepara cada versión:

```sh
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan optimize
```

Si compilas en CI, publica `public/build` junto con el código. En la primera instalación real, prescinde de `migrate --seed`, que carga mesas y productos de ejemplo. Si vas a configurar la carta desde cero, ejecuta:

```sh
php artisan restaurant:admin
php artisan permission:create-role gerente web
php artisan permission:create-role mesero web
php artisan permission:create-role cocinero web
```

Si partes de otra sede, importa su configuración en lugar de crear los roles manualmente:

```sh
# Sede de origen
php artisan restaurant:template export sede-base.json

# Sede nueva, con las migraciones aplicadas y sin datos operativos
php artisan restaurant:template import sede-base.json
php artisan restaurant:admin
```

La plantilla copia plano, insumos, precios y recetas, sin ventas, empleados ni credenciales. Las mesas empiezan libres y los insumos en cero. Cada sede opera con su propia base y configuración.

En actualizaciones, conserva un respaldo verificable de MySQL antes de migrar y reinicia los servicios persistentes después de publicar (`php artisan reverb:restart` y `php artisan queue:restart`, con un supervisor que los vuelva a iniciar). Comprueba que `/up` responde, que dos sesiones ven **En vivo** y que una comanda aparece en Cocina al enviarla desde Salón. Si habilitaste entregas, prueba un PDF y un envío a un destinatario de prueba.

## Desarrollo y pruebas

- `app/Services/`: reglas de Salón, catálogo, Caja, sueldos y notas.
- `routes/web.php`: rutas web y API autenticada por sesión. `routes/channels.php`: autorización del canal WebSocket.
- `resources/js/features/`: módulos de la interfaz. `resources/js/app/workspace.js`: sincronización de datos y avisos.
- `public/`: punto de entrada y archivos de la PWA. `public/build/` se genera con Vite.

```sh
php artisan test --compact
node --test tests/frontend/motion.test.mjs tests/frontend/service.test.mjs
npm run build
```

La suite de Laravel verifica, entre otros flujos, permisos, comandas concurrentes, existencias, agrupación de mesas, pagos y arqueos. El build incluye el chequeo de tipos mediante `vue-tsc`.
