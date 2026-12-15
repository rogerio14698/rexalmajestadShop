# Despliegue del Mail Club (Stripe Billing) — RexalmajestadShop

Guía para llevar el Mail Club a producción. Todo lo marcado como **manual** lo ejecuta una persona en el VPS o en el panel de Stripe; la aplicación no hace nada de esto sola.

## 1. Variables de entorno

| Variable | Obligatoria | Notas |
|---|---|---|
| `APP_URL` | Sí | URL pública con `https://`. Los enlaces firmados (cancelar pago, verificar correo) y los de Stripe dependen de ella. |
| `APP_ENV=production`, `APP_DEBUG=false` | Sí | |
| `STRIPE_KEY` | Sí | Clave publicable **live** (`pk_live_…`). |
| `STRIPE_SECRET` | Sí | Clave secreta **live** (`sk_live_…`). Nunca en el repositorio. |
| `STRIPE_WEBHOOK_SECRET` | Sí | Secreto del endpoint de webhook **live** (`whsec_…`, distinto del de test). |
| `MAIL_CLUB_STRIPE_PRICE_ID` | Sí | `price_…` mensual recurrente **creado en modo live** (los Price de test no existen en live). |
| `COMMERCE_CURRENCY` | Sí | `EUR`. El Price debe estar en esta moneda o el Checkout se bloquea. |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Sí | SMTP real (verificación de cuentas, avisos de pedido). Prueba con `php artisan mail:test`. |
| `QUEUE_CONNECTION`, `CACHE_STORE` | Sí | Los bloqueos anti‑duplicado de las altas usan locks de caché: usa `database` o `redis` (no `array`; `file` solo si hay un único servidor). |
| `ADMIN_DOMAIN` | Opcional | Por defecto `admin.rexalmajestad.com`. Se lee con `env()`: con `config:cache` se usa el valor por defecto. |
| `BUSINESS_*` | Antes de facturar | Datos fiscales del emisor (sin ellos no se emiten facturas de pedidos). |

El Price ID **no** se guarda en base de datos ni se edita desde el panel: solo viene del entorno. El texto "Precio mostrado" del panel es informativo; el importe real lo cobra Stripe.

## 2. Configuración manual en Stripe (modo live)

1. **Price**: Productos → crear producto "Mail Club" → precio **recurrente, mensual, EUR, importe fijo** (p. ej. 10 €). Copia su `price_…` a `MAIL_CLUB_STRIPE_PRICE_ID`.
2. **Webhook**: Desarrolladores → Webhooks → añadir endpoint `https://TU_DOMINIO/pagos/stripe/webhook` con estos eventos:
   - Suscripciones: `customer.subscription.created`, `customer.subscription.updated`, `customer.subscription.deleted`, `invoice.paid`, `invoice.payment_failed`.
   - Pedidos (ya existentes): `checkout.session.completed`, `checkout.session.expired`, `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`.
   Copia el *signing secret* a `STRIPE_WEBHOOK_SECRET`. Un solo endpoint sirve para pedidos y suscripciones.
3. **Customer Portal**: Configuración → Facturación → Portal de cliente → **guardar la configuración en modo live** (la de test no se hereda). Activa: actualizar método de pago, ver facturas, **cancelar suscripción** (recomendado "al final del periodo") y, si quieres, reanudar.
4. **Emails de Stripe** (recibos y fallos de pago): Configuración → Emails de clientes. Activa los de pago fallido para que el cliente sea avisado.
5. **Reintentos de cobro** (Smart Retries): Configuración → Facturación → Suscripciones → define qué ocurre tras agotar los reintentos (cancelar la suscripción). La app refleja el estado que Stripe notifica.

## 3. Pasos de despliegue (manual, en este orden)

```bash
# 1. Copia de seguridad de la base de datos y de storage/app/private
# 2. Modo mantenimiento
php artisan down
# 3. Código y dependencias
git pull && composer install --no-dev --optimize-autoloader
npm ci && npm run build
# 4. Migraciones (aditivas, ver sección 4)
php artisan migrate --force
# 5. Contenido inicial neutro del club (opcional; NO ejecutes DatabaseSeeder en producción)
php artisan db:seed --class=MailClubSeeder --force
# 6. Cachés
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan storage:link   # solo si no existe
# 7. Salir de mantenimiento
php artisan up
```

Cron del scheduler (libera reservas de stock y emite facturas pendientes):

```
* * * * * cd /ruta/al/proyecto && php artisan schedule:run >> /dev/null 2>&1
```

## 4. Migraciones pendientes

Todas son aditivas (no borran ni modifican datos existentes). Probadas con `migrate:fresh`, rollback y reaplicación en SQLite y MariaDB 10.4.

| Migración | Qué hace |
|---|---|
| `2026_12_14_100000_add_cart_id_to_orders_table` | Columna `orders.cart_id` (nullable). |
| `2026_12_14_1430xx_*` (5 archivos) | Tablas de Laravel Cashier: columnas `stripe_id`, `pm_type`, `pm_last_four`, `trial_ends_at` en `users`; `subscriptions`; `subscription_items`. **Cashier 16 no las carga solo: ya están publicadas en el proyecto.** |
| `2026_12_15_100000_create_mail_club_tables` | Tablas `mail_club_*` y `navigation_links`; `addresses.phone`; `subscriptions.current_period_end` y `last_stripe_event_at`. Crea la configuración del club **cerrada** y el enlace de menú **oculto**. |
| `2026_12_15_110000_seed_builtin_navigation_links` | Filas de los enlaces fijos del menú. |
| `2026_12_15_120000_add_logout_and_category_navigation_links` | Fila "Cerrar sesión" y sincronización de categorías con el módulo de enlaces. |
| `2026_12_15_130000_reset_category_navigation_order` | Orden inicial de las categorías en el menú. |
| `2026_12_17_100000_add_cutoff_day_to_mail_club_settings` | Columna `cutoff_day` (por defecto 15): día de corte mensual. |
| `2026_12_17_110000_add_mailclub_period_to_subscriptions` | Columna indexada `subscriptions.mailclub_period` (edición a la que pertenece la suscripción). Las existentes quedan `NULL` y entran en cualquier edición. |
| `2026_12_17_120000_create_mail_club_consents_table` | Registro de aceptación de los términos de envío y compra (`envios`, `compra-y-devoluciones`). |
| `2026_12_17_130000_add_shipment_notice_fields_to_mail_club_shipments` | `shipment_marked_at` y `shipment_notified_at` en los envíos. |

## 4.1 Corte mensual, envíos y cola de correos

- **Corte**: el valor de `cutoff_day` (1–28, por defecto 15) se edita en *Mail Club → Configuración*. Desde las 00:00 (zona `Europe/Madrid`) del día de corte, las nuevas suscripciones van a la edición del mes siguiente y la web lo indica.
- **Asignación**: `mailclub_period` se fija al crear la suscripción en la base de datos (webhooks de Cashier, `SubscriptionSync`), no al iniciar el pago. Un pago iniciado antes del corte pero completado después queda en la edición siguiente.
- **Términos**: el alta exige aceptar los términos de envío y de compra. Las páginas legales se gestionan en `/admin/legal-documents`, con los slugs indicados.
- **Marcar envío**: en *Mail Club → Suscriptores* la columna "Enviado" se puede marcar o desmarcar. El correo al cliente se programa 4 minutos después y solo se envía si la marca sigue vigente. Desmarcar antes de ese plazo lo cancela.
- **Cola**: el correo usa la cola de Laravel con el limitador `mailclub-shipping` (5 envíos por minuto, definido en `AppServiceProvider`). Requiere `QUEUE_CONNECTION=database` (o `redis`) y un worker activo en el VPS:

  ```bash
  php artisan queue:work --queue=default --sleep=3 --tries=3
  ```

  Gestiónalo con Supervisor (`autostart`, `autorestart`) y reinícialo tras cada despliegue con `php artisan queue:restart`.

## 5. Puesta en marcha del club

1. Panel → **Mail Club → Configuración**: completa textos, "precio mostrado" y pulsa **Comprobar precio en Stripe** (debe decir "válido para vender"). Fechas de corte/cobro/envío: déjalas vacías hasta definirlas (la web muestra "Por definir").
2. Crea y publica una edición, márcala como actual.
3. Panel → **Contenido → Enlaces de la web**: activa "Mail Club" en el menú.
4. Cuando todo esté listo, activa **Suscripciones abiertas**. Mientras esté cerrado, nadie puede suscribirse aunque el enlace sea visible.

## 6. Almacenamiento privado

- El contenido digital privado se sube al disco `local` (`storage/app/private/mail-club/`), fuera de `public/`. Se entrega solo por `/cuenta/mail-club/contenido/{id}` tras comprobar sesión, email verificado, suscripción válida y reglas de la edición.
- Incluye `storage/app/private` en las copias de seguridad.
- El servidor web **no** debe servir `storage/` directamente; solo `public/` (y `public/storage` → `storage/app/public` para imágenes públicas).

## 7. Operación y vigilancia

- **Duplicados**: si Stripe notifica una segunda suscripción viva para el mismo cliente, se escribe un log `CRITICAL` ("suscripción duplicada detectada"). Cancela una desde el panel de Stripe y reembolsa si procede. Configura alertas sobre logs `CRITICAL`.
- **Webhooks**: Stripe → Webhooks → entregas fallidas. La app responde 500 ante errores transitorios y Stripe reintenta; los eventos repetidos se ignoran.
- **Admin**: *Mail Club → Suscriptores* es solo lectura. La columna **Teléfono** muestra el número de contacto del perfil, no el teléfono de la dirección de envío. El estado de una suscripción solo lo cambian Stripe y sus webhooks.
- **Envíos**: nada se genera ni se marca como enviado solo. El administrador usa "Generar envíos para revisar" en cada edición.

## 8. Comprobaciones tras desplegar (manual)

1. `php artisan mail:test tu@correo.com` → llega el correo.
2. Registro de un usuario nuevo → llega el correo de verificación con enlace `https://`.
3. Suscripción real con una tarjeta propia (importe real) o, antes de abrir al público, con claves live y un cupón del 100 % creado por ti. Verifica: webhook `200` en Stripe, suscripción "Activa" en la cuenta, factura/recibo.
4. Portal de cliente: abre, cancela al final del periodo, vuelve a la web y comprueba "Reactivar".
5. Compra de un producto con tarjeta y con PayPal (flujos de pago único; no se han modificado con el Mail Club).

## 9. Pendiente de validación en Stripe (no probado)

- **`invoice.payment_failed` con una renovación real**: simular con **Stripe Test Clocks** en modo test (avanzar el reloj con una tarjeta que falle en la renovación, p. ej. `4000 0000 0000 0341`) y comprobar `past_due`, aviso al cliente y bloqueo de acceso al contenido.
- Fin de periodo tras cancelación programada (`customer.subscription.deleted`) con Test Clock.
- Reanudar desde la web (`Reactivar suscripción`) contra Stripe real en test.
- Versión de API del endpoint de webhook (Cashier usa `2026-08-26.dahlia`); la sincronización admite los formatos actuales y heredados de factura/suscripción, pero conviene verificar un evento real de cada tipo.
