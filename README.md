# Evanesce

Aplicación de mensajería efímera con cifrado de extremo a extremo (E2EE), pensada como PWA instalable para Android y escrita sin frameworks ni paso de build. Los mensajes se cifran en el navegador, se entregan una sola vez y se destruyen en el servidor en el momento en que el receptor los consulta.

**Demo:** https://evanesce.45.79.220.248.sslip.io/

## Inspiración

Este proyecto está inspirado en **Evanesce**, la aplicación de mensajería clandestina que aparece en la cuarta temporada de la serie ***You*** (Netflix), ambientada en Londres.

En la trama, Joe Goldberg la describe como *"la favorita de la élite y los paranoicos"*. Funciona como un canal de comunicación anónimo y sin rastro:
* **Mensajes efímeros:** Cada texto se autodestruye segundos después de ser leído, sin dejar historial ni caché.
* **Cero evidencia:** Bloquea capturas de pantalla y está pensada para que nadie pueda rastrear la conversación ni la identidad real de los participantes.
* **Estética minimalista:** Interfaz oscura, críptica y un ícono discreto (`e` en minúscula sobre fondo negro) diseñado para pasar desapercibido en la pantalla de bloqueo.

*Nota: **Evanesce** es una app ficticia creada para la serie; este repositorio es una implementación real inspirada en ese concepto como PWA minimalista con cifrado en el cliente (AES-GCM 256-bit).*

## Capturas

| Escritorio | Móvil |
| --- | --- |
| <img src="screenshots/login.png" width="600" alt="Pantalla de acceso"> | <img src="screenshots/mobile-chat.png" width="240" alt="Chat de la sala"> |

| QR de la sala | Mensaje efímero |
| --- | --- |
| <img src="screenshots/mobile-qr.png" width="240" alt="QR para compartir la sala"> | <img src="screenshots/mobile-message.png" width="240" alt="Mensaje revelado mientras se mantiene pulsado"> |

## Características

- **Mensajes efímeros y read-once:** cada mensaje se borra de MySQL al entregarse al primer receptor y expira automáticamente a los 10 minutos si nadie lo lee.
- **E2EE en el cliente:** `room_hash = SHA-256(código de sala)`; clave AES-GCM de 256 bits derivada con PBKDF2 (100.000 iteraciones, salt = `room_hash`) y IV aleatorio de 12 bytes por mensaje. El servidor solo almacena ciphertext e IV en base64.
- **Texto y fotos:** los mensajes usan un sobre JSON cifrado (`text` o `image`). Las fotos se redimensionan y compresan en el navegador a JPEG (máx. 1600 px) antes de cifrarse; nunca viajan en claro.
- **Revelado seguro:** el mensaje llega difuminado y solo se muestra mientras se mantiene pulsado. Al soltar, cambiar de ventana o minimizar la app, se quema con animación y se elimina del DOM (revocando cualquier blob URL).
- **Salas persistentes:** el código de sala se guarda en `localStorage` y se entra automáticamente al recargar. `SALIR` pide confirmación en un desplegable; solo al confirmar se borra la sala y la sesión.
- **Sala aleatoria:** `GENERAR SALA` crea un código del tipo `palabra-<16 hex>` y entra directamente.
- **QR:** `ESCANEAR QR` abre la cámara para unirse a una sala; `COMPARTIR QR` muestra el QR de la sala y permite compartir la imagen PNG o el enlace (Web Share API con fallback a copiar enlace).
- **Notificaciones Web Push:** con la app cerrada se muestra una notificación genérica (“Nuevo mensaje en la sala”), sin texto ni fotos. El permiso se pide desde un botón en el chat y al confirmar `SALIR` se desuscribe el dispositivo.
- **Multiparticipante:** cualquier persona con el código o QR puede entrar. El remitente no recibe su propio mensaje; como la entrega es read-once, en salas de 3+ participantes el primero que consulta consume el mensaje.
- **PWA:** `manifest.json`, Service Worker con caché del shell estático, iconos e instalación en pantalla completa. El shell funciona offline; los endpoints de mensajes nunca se cachean.

## Stack

- **Frontend:** HTML + JavaScript vanilla, Tailwind CSS vía CDN, Web Crypto API.
- **QR:** `vendor/qrious.min.js` (generación) y `vendor/html5-qrcode.min.js` (escaneo con cámara).
- **Backend:** PHP 8.3 procedural con PDO, sin framework.
- **Base de datos:** MySQL 8 / MariaDB (`ephemeral_messages` y `push_subscriptions`).
- **Notificaciones:** Web Push con `minishlink/web-push` (dependencias de Composer vendorizadas en `vendor/`).
- **Servidor:** Apache 2.4 + HTTPS con Let's Encrypt.

No hay build, lint ni tests automatizados.

## Estructura

```text
evanesce/
├── index.html              # Interfaz, cifrado E2EE, fotos, QR y notificaciones
├── send.php                # Inserta mensaje cifrado y lanza push genérico
├── poll.php                # Entrega read-once con transacción + FOR UPDATE
├── push.php                # Clave pública VAPID y alta/baja de suscripciones
├── push_send.php           # Envío Web Push best-effort y limpieza de suscripciones
├── db.php                  # Conexión PDO + configuración VAPID (plantilla local)
├── schema.sql              # Tablas ephemeral_messages y push_subscriptions
├── manifest.json           # Manifest PWA
├── sw.js                   # Service Worker: shell cache, push y notificationclick
├── icon.svg                # Icono fuente
├── icons/                  # Iconos PNG 192/512
├── vendor/                 # Librerías QR y dependencias Composer
├── composer.json/lock      # Dependencias PHP
├── screenshots/            # Capturas para la documentación
├── deploy/
│   └── evanesce.conf       # Vhost Apache de referencia (HTTP)
└── deploy.sh               # Deploy por rsync + permisos + reload
```

## Cómo funciona

1. El cliente deriva `room_hash` y la clave AES-GCM a partir del código de sala.
2. `send.php` guarda `ciphertext` e `iv` con expiración de 10 minutos.
3. `poll.php` abre una transacción, selecciona el mensaje más antiguo de la sala cuyo `sender_id` no sea el actual con `FOR UPDATE`, lo borra en la misma transacción y lo devuelve.
4. El cliente descifra el sobre JSON: texto o imagen. Las imágenes se muestran desde un blob URL local que se revoca al quemar el mensaje.
5. Si hay dispositivos suscriptos, `send.php` envía un Web Push genérico (`{"type":"new_message"}`) excepto al remitente (`client_id`). El Service Worker muestra la notificación; al tocarla enfoca la PWA o la abre, y la app consulta el mensaje.

La tabla `push_subscriptions` guarda `room_hash`, `client_id`, endpoint y claves de suscripción; los endpoints que responden 404/410 se eliminan automáticamente.

## Uso local

Requisitos: PHP 8 con `pdo_mysql`, `openssl`, `mbstring`, `curl` y `json`; MySQL/MariaDB.

1. Crear la base y las tablas:
   ```bash
   mysql -u root -p < schema.sql
   ```
2. Configurar credenciales y claves VAPID en `db.php` (el repo incluye valores vacíos por defecto).
3. Servir la carpeta:
   ```bash
   php -S 127.0.0.1:8000
   ```

Abrir `http://localhost:8000`. `crypto.subtle` y el Service Worker requieren HTTPS o `localhost`. Tailwind se carga desde CDN, por lo que se necesita conexión a internet para los estilos.

Para reinstalar las dependencias PHP (ya están vendorizadas):

```bash
composer install --no-dev --optimize-autoloader
```

## Despliegue

El sitio se publica en Apache con HTTPS (Let's Encrypt) usando `deploy.sh`:

```bash
SSHPASS='...' ./deploy.sh
```

El script sincroniza el proyecto por `rsync`, ajusta permisos (`www-data`, directorios 755, archivos 644, `db.php` 640) y recarga Apache. Excluye `db.php`, `composer.json`, `composer.lock`, `deploy/`, `AGENTS.md` y PDFs para no pisar configuración/secretos del servidor.

Instalación inicial en el servidor:

1. Importar `schema.sql` y crear un usuario MySQL dedicado.
2. Crear `/var/www/evanesce/db.php` con las credenciales reales y las claves VAPID (`$vapidPublicKey`, `$vapidPrivateKey`, `$vapidSubject`).
3. Copiar `deploy/evanesce.conf` a `/etc/apache2/sites-available/evanesce.conf`, habilitarlo y recargar Apache.
4. Emitir el certificado con `certbot --apache -d <dominio> --redirect`.
5. Mantener el alias `Alias /icons/ /var/www/evanesce/icons/` en ambos vhosts: sin él, el alias global `/icons/` de Apache tapa los iconos de la app.

## Notas de seguridad y limitaciones

- No hay historial ni almacenamiento permanente de mensajes; los mensajes no leídos expiran a los 10 minutos.
- Cualquier persona que conozca el código o escanee el QR puede entrar y descifrar. El código de sala y el `client_id` se guardan en `localStorage` del dispositivo; `SALIR` borra ambos.
- El payload de las notificaciones es siempre genérico; nunca incluye texto ni imágenes.
- En iOS, Web Push requiere la PWA instalada en la pantalla de inicio (iOS 16.4+). En Android funciona con la PWA instalada sobre HTTPS.
- Las fotos se recomprimen a JPEG en el cliente (se pierde transparencia y metadatos); el ciphertext máximo aceptado es de 5.000.000 caracteres.
- Si hay más de dos participantes, todos los dispositivos suscriptos reciben el aviso, pero el primer `poll.php` que llega consume y borra el mensaje.
