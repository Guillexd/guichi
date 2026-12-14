# Guichi · Cocina & Café

Aplicación de restaurante en español: Laravel 13, Vue 3, componentes basados en shadcn-vue (Reka UI), Tailwind 4, roles con Spatie y actualizaciones mediante Laravel Reverb + Echo. Moneda: soles (PEN). La caja usa la zona horaria `APP_TIMEZONE`, inicialmente `America/Lima`.

## En esta carpeta

La aplicación usa MySQL 8.4 (`guichi_restaurante`). Se conservaron los datos de la instalación anterior; `database/database.sqlite` queda como copia del momento del traslado y ya no recibe operaciones. Inicia MySQL en Laragon. Los recursos de Vue están compilados. Para arrancar tras reiniciar el equipo, abre dos terminales en la raíz:

```sh
# Terminal 1 (omite este proceso si Laragon ya sirve la aplicación)
php artisan serve --port=8000
```

```sh
# Terminal 2
php artisan reverb:start --host=127.0.0.1 --port=8080
```

Con `artisan serve`, abre `http://localhost:8000`. Si usas un sitio de Laragon, su raíz pública debe apuntar a `public/`. Reverb debe seguir ejecutándose incluso si utilizas Laragon para servir HTTP. El indicador **En vivo** confirma la suscripción al canal privado; si ves **Sin tiempo real**, puedes actualizar manualmente con el botón junto al indicador. La reconexión sincroniza automáticamente la pantalla una vez. Para modificar Vue o CSS: `npm run dev`; para generar los recursos estáticos: `npm run build`.

## Instalar Guichi

- **Chrome o Edge**: entra a Guichi y elige **Instalar Guichi** en el menú lateral o en el menú del navegador. En Android también puede figurar como **Agregar a la pantalla principal**.
- **iPhone o iPad**: desde Safari, abre **Compartir → Añadir a pantalla de inicio**.
- La instalación y la pantalla de desconexión funcionan con **HTTPS**, o en `localhost` para desarrollo. Si los teléfonos entran por la IP del servidor en la red del restaurante, usa HTTPS también en esa dirección (y WSS para Reverb).
- Las comandas, los pagos y la consulta del estado actual requieren conexión. La aplicación instalada muestra una pantalla para reintentar cuando no puede acceder al servidor.

## Accesos locales

| Perfil | Correo |
|---|---|
| Administradora | `admin@guichi.test` |
| Gerente | `gerente@guichi.test` |
| Mesera | `mesero@guichi.test` |
| Cocinero | `cocina@guichi.test` |
| Segunda cocinera | `cocina2@guichi.test` |

Contraseña de demostración: `Guichi-demo-2026`. Los botones del login local rellenan las credenciales. Para probar varios roles simultáneamente usa perfiles de navegador independientes (dos pestañas normales comparten sesión).

## Recorrido de una cuenta

1. **Mesero → Salón**: abre una mesa numerada. Puedes unir otra mesa libre o consolidar dos cuentas abiertas; las comandas pasan al grupo conservando el cocinero asignado. Para corregir una unión, abre la mesa que quieres retirar y elige **Separar mesa**. Revisa qué comandas se quedan o pasan a la cuenta nueva. Si ninguna se mueve, la mesa queda libre. La separación está disponible antes de recibir abonos o enviar la cuenta a Caja.
2. **Nueva comanda**: selecciona platos y cantidades, escribe la nota de cocina y envía. La reserva de insumos es inmediata. Las porciones disponibles las limita el ingrediente más escaso de la receta. Si falta stock, no se guarda ni descuenta una parte de la comanda.
3. **Editar**: mientras está pendiente puedes agregar o quitar platos. Guardar una comanda vacía la anula y devuelve la reserva. Una comanda tomada se bloquea para evitar que cambie lo que el cocinero ya está preparando. Para un adicional, crea otra comanda sobre la misma cuenta.
4. **Cocinero → Cocina**: toma una comanda pendiente. Solo su responsable puede marcarla lista. El mesero recibe el nuevo estado y confirma la entrega desde la mesa.
5. **Mesero → Enviar cuenta a caja**: cuando todas las comandas están servidas o anuladas, envía la cuenta completa. Las mesas permanecen ocupadas y el pedido queda bloqueado. En **Caja → Listas para cobrar**, el gerente o administrador revisa los productos, elige efectivo, Yape, Plin u otra billetera y registra el pago. Se libera el grupo y se ofrece la nota PDF. Una cuenta vacía se puede cerrar sin registrar ingresos.

## Administración

**Turno de caja:** abre un turno con el fondo físico inicial. Los cobros, ingresos, egresos y sueldos exigen el identificador del turno abierto; una pantalla de un turno anterior no puede registrar movimientos en el nuevo. Distribuye el importe entre efectivo, Yape, Plin y otra billetera. «Completar» rellena el saldo en un medio. Al cerrar, cuenta el efectivo físico: el esperado es fondo inicial más entradas en efectivo menos salidas en efectivo. La diferencia se guarda con el turno; las billeteras tienen netos separados. Los movimientos anteriores al traslado siguen figurando en el historial sin asignarles turnos ficticios.

**Abonos de mesa:** en el salón selecciona una mesa → **Cobrar aquí · parcial o total**. En Caja también puedes elegir **Abonar**. Todas las comandas deben estar servidas o anuladas. Elige el importe (todo, mitad, un tercio, dos tercios o cantidad libre), distribuye ese importe entre los medios de pago y, si corresponde, marca **Liberar solo la mesa que paga**. El abono entra en el turno actual; el saldo queda en las demás mesas. La última mesa no puede liberarse mientras quede deuda. Un nuevo grupo conserva los abonos de las cuentas unidas, y la nota final suma los pagos sin volver a cobrarlos. El cobro físico en salón requiere turno abierto, igual que en caja.

**Caché:** `RestaurantBoard` guarda productos, precios y composición de las recetas en `restaurant:catalog:v2` durante diez minutos usando el almacén `database`. Los cambios al catálogo invalidan la clave después del commit. Las porciones se recalculan cuando se solicita el catálogo, no al consultar, por ejemplo, únicamente el turno de caja.

**Tiempo real y celulares:** configura `BROADCAST_CONNECTION=reverb`. `NotifyRestaurant` envía por el canal privado `restaurant` las áreas que cambiaron. La aplicación agrupa los avisos consecutivos y consulta únicamente los datos autorizados afectados; los informes de Caja, Insumos y Equipo se actualizan si esa vista está abierta. El dispositivo que confirma el cambio usa las áreas devueltas por su propia operación y no recibe su mismo aviso. No hay sondeo HTTP periódico: se sincroniza al abrir, reconectar o actualizar manualmente. Los vencimientos de sueldos se consultan una vez al cambiar el día. Para Wi-Fi, inicia Laravel y Reverb escuchando en la IP del servidor (o `--host=0.0.0.0`) y usa esa IP en los teléfonos. Para HTTPS, publica Reverb con WSS y configura un supervisor para mantener el proceso disponible.

- **Insumos y carta** (administrador): edita insumos, mínimos, productos, precios y recetas. Todos tienen estados activo, suspendido y archivado. Suspender un insumo retira de la carta los platos que lo usan; las comandas ya registradas pueden continuar. Para archivar un insumo, primero ajusta el stock a cero y resuelve las comandas pendientes que podrían devolverlo. Cambia la unidad solo antes de que el insumo tenga uso. Las recetas se pueden cambiar cuando ya no tienen comandas pendientes; el nombre y precio de las líneas registradas se conservan. Los productos e insumos archivados se consultan y reactivan desde el filtro **Archivados**.
- **Caja** (gerente/administrador): **Operación** agrupa el turno y las cuentas enviadas desde Salón, con búsqueda por mesa o número de cuenta. En **Revisar cuenta** se consulta el consumo y se registra un abono o el pago del saldo. **Movimientos y ventas** permite consultar una fecha, y **Cierres de turno** reúne los arqueos y sus movimientos. El neto de caja es movimiento de dinero, no utilidad contable.
- **Categorías** (administrador): en **Insumos → Categorías** puedes crear, editar, ordenar y eliminar grupos de la carta. Para eliminar una categoría usada debes indicar dónde mover sus productos; las recetas y el historial se conservan.
- **Equipo** (gerente/administrador): la agenda de sueldos distingue pagos vencidos, de hoy y próximos. Los avisos dentro de Guichi y el contador de Equipo señalan los sueldos por pagar. Al confirmar un pago, se registra un egreso en el turno abierto y se avanza al siguiente vencimiento según la frecuencia: diaria, semanal, quincenal (15 días) o mensual. En **Historial de pagos** se puede filtrar por empleado y consultar la fecha, el importe, los medios, el turno y quién registró el pago. Se pueden programar descansos sin superposiciones. Solo administración puede dar de alta cuentas.
- **Descuento manual de sueldo:** al pagar, puedes escribir un importe en soles. El historial conserva el sueldo base, el descuento y el neto registrado en Caja. Los permisos del período están disponibles como referencia. Si dejas el campo vacío, se paga el sueldo completo.
- **Cuentas de empleados** (administrador): edita nombre, correo, rol y contraseña. Suspender bloquea el acceso y mantiene el calendario de sueldos; reactivar requiere iniciar sesión de nuevo. Dar de baja cierra el acceso de forma definitiva y mantiene el historial, incluidos los pagos pendientes hasta la fecha de baja. Las comandas en preparación pasan a estar sin asignar para que otro cocinero pueda continuarlas. Las bajas siguen en el filtro **Bajas** de Empleados y en el historial.

## Instalación nueva

Requisitos: PHP 8.3+ con `pdo_mysql`, Composer, una base MySQL vacía con usuario y contraseña configurados en `.env`, y Node compatible con Vite 8 (p. ej. Node 22.22+). Las pruebas por defecto usan `pdo_sqlite` en memoria; si pruebas con MySQL utiliza una base exclusiva para pruebas, nunca la de operación.

```sh
composer install
# Copia .env.example a .env si todavía no existe.
php artisan key:generate
php artisan reverb:install --no-interaction
php artisan migrate --seed
npm ci
npm run build
```

`reverb:install` genera las claves locales y las variables `VITE_REVERB_*`. Compila después de configurarlas. Para varios dispositivos usa el nombre/IP del servidor accesible en la red y configura los puertos del sitio y del WebSocket. Para HTTPS, publica Reverb mediante WSS con un proxy. En producción configura `APP_ENV=production`, `APP_DEBUG=false`, credenciales y base propias; no copies la base de demostración. El seeder no crea los usuarios demo en producción. `php artisan restaurant:admin` crea la primera cuenta administrativa con contraseña solicitada en consola.

## Verificación

### Operación visual

En **Cocina**, arrastra una comanda de *Por tomar* a *En preparación* para asignártela, y después a *Para entregar*. Se comprueba la versión que viste al iniciar el arrastre. En **Salón**, suelta una mesa sobre otra para agruparlas directamente. Dos mesas libres abren una sola cuenta; con mesas ocupadas se conservan las comandas. En el plano puedes arrastrar toda la tarjeta con el dedo. Los grupos comparten color y se elevan juntos al pasar el puntero. Las etiquetas distinguen pedidos listos, cuentas en caja y mesas pagadas. **Activar sonido** en Salón o Caja habilita los avisos de esa sesión. La bandeja de cobros pendientes se muestra independientemente del día de historial seleccionado.

### Notas de venta y entregas

Al cobrar se guarda el detalle de la venta y se abre la nota. También puedes volver a abrirla en **Caja → Movimientos del día → Nota PDF**. Elige rollo de **58 u 80 mm**, **A6, A5, A4 o Carta**, abre el PDF e imprime desde el visor. Al imprimir en rollo, configura el mismo ancho y escala 100 % en la impresora. La nota de venta es un documento interno, no un comprobante fiscal electrónico.

Configura `RESTAURANT_BRANCH` para el nombre de la sede. Para envíos por correo configura el transporte SMTP (`MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`). El transporte `log` local no entrega correos. Para ambos canales usa `QUEUE_CONNECTION=database` y deja un worker en ejecución:

```sh
php artisan queue:work --tries=3 --timeout=60
```

**WhatsApp:** define `WHATSAPP_ENDPOINT` (URL HTTPS de tu servicio), `WHATSAPP_TOKEN` (Bearer opcional) y `APP_URL` (URL pública de esta sede). Al solicitar el envío se encola un POST JSON al endpoint configurado en el servidor:

```json
{"to":"+51987654321","message":"Gracias por tu visita a Guichi. Tu nota de venta: …","receipt_url":"https://tu-sede/notas/compartida/42?…","visit_id":42}
```

Tu servicio debe responder `2xx`; recibe `Idempotency-Key` estable en los reintentos de un mismo trabajo. `receipt_url` es un enlace firmado, específico para esa cuenta y formato, válido 24 horas. Un envío **en cola** no significa entregado. Consulta `php artisan queue:failed` para los fallos y reinicia los workers con `php artisan queue:restart` al cambiar la configuración. Los endpoints de caja requieren sesión y rol de gerente/administrador; los envíos además tienen límite de frecuencia.

### Abrir otra sede a partir de la configuración actual

Cada sede es una instalación independiente. En la sede de origen exporta el plano, los insumos, los precios y las recetas:

```sh
php artisan restaurant:template export sede-base.json
```

En la nueva instalación configura una **base vacía**, `APP_KEY`, `APP_URL`, `RESTAURANT_BRANCH`, claves de Reverb y colas propios. Copia el JSON, instala las dependencias, migra **sin** `--seed` e importa:

```sh
php artisan migrate
php artisan restaurant:template import sede-base.json
php artisan restaurant:admin
npm ci
npm run build
```

No se copian ventas, cuentas, empleados ni credenciales. Las mesas empiezan libres y los insumos en cero; registra las entradas de apertura desde **Insumos**. La importación rechaza una sede con catálogo u operaciones para evitar mezclar datos. No hay sincronización de ventas entre sedes.

### Estructura del frontend

`resources/js/features/` contiene los cortes verticales `floor`, `kitchen`, `orders`, `inventory`, `finance`, `receipts`, `staff` y `session`. `app.ts` inyecta los puertos de las funcionalidades. El dominio de pagos, el adaptador de caja, los componentes de reparto/arqueo y los gestos táctiles usan TypeScript estricto. Conviven con módulos anteriores en JavaScript. `npm run typecheck` comprueba los tipos con `vue-tsc` y se ejecuta antes de cada build. Los adaptadores de red y tiempo real están en `shared/adapters/`; `app/workspace.js` coordina las lecturas y las notificaciones.

### Pruebas y compilación

```sh
php artisan test --compact
node --test tests/frontend/service.test.mjs
npm run build
```

Las pruebas usan SQLite en memoria. Cubren permisos, cambios obsoletos, exclusividad de cocina, recetas y faltantes, unión de cuentas, cobro sin duplicados, pagos periódicos y conflictos de descansos.
