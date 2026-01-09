# Correos Masivos SaaS - Sistema Multi-Tenant

Sistema SaaS multi-tenant en Laravel para envío de correos masivos individualizados, respetando las políticas de Google y proveedores de correo.

## Características Principales

- **Multi-tenancy**: Aislamiento completo de datos por tenant_id
- **Variables Personalizadas**: Cada tenant define sus propias variables (EMPRESA, RESPONSABLE, CIUDAD, etc.)
- **Contactos Internos**: Gestión de contactos con soporte para variables personalizadas
- **Listas de Contactos**: Organización de contactos en listas estáticas o dinámicas
- **Importación de Excel**: Mapeo automático de columnas a variables personalizadas
- **Plantillas con Variables**: Motor de renderizado con sintaxis {{VARIABLE}}
- **Campañas**: Envío desde Excel o contactos internos
- **Cola de Envío**: Procesamiento mediante cron con límites por remitente
- **Historial de Envíos**: Filtros avanzados y detalles completos

## Requisitos

- PHP 8.2+
- MySQL 8.0+ / PostgreSQL 13+
- Composer 2.x
- Redis (opcional, para colas)

## Instalación

```bash
# Clonar repositorio
git clone <repository-url> correos
cd correos

# Instalar dependencias
composer install

# Configurar entorno
cp .env.example .env
php artisan key:generate

# Configurar base de datos en .env
# DB_DATABASE=correos_saas
# DB_USERNAME=root
# DB_PASSWORD=

# Ejecutar migraciones
php artisan migrate

# Configurar cron
* * * * * cd /path/to/correos && php artisan schedule:run >> /dev/null 2>&1
```

## Estructura del Sistema

### Tablas Principales

| Tabla | Descripción |
|-------|-------------|
| `tenants` | Organizaciones/empresas |
| `users` | Usuarios por tenant |
| `senders` | Remitentes con config SMTP/OAuth |
| `custom_fields_definitions` | Variables personalizadas |
| `contacts` | Contactos internos |
| `lists` | Listas de contactos |
| `list_contacts` | Relación lista-contacto |
| `templates` | Plantillas de correo |
| `campaigns` | Campañas de envío |
| `campaign_recipients` | Destinatarios de campaña |
| `email_queue` | Cola de envío |

### Variables Personalizadas

Cada tenant puede definir variables como:

```json
{
  "name": "EMPRESA",
  "label": "Empresa",
  "type": "text",
  "required": false
}
```

Uso en plantillas: `{{EMPRESA}}`, `{{RESPONSABLE}}`, `{{CIUDAD}}`

### Ejemplo de Plantilla

**Asunto:**
```
Solicitud de Certificado - {{EMPRESA}} - Periodo {{PERIODO}}
```

**Cuerpo:**
```html
Estimados: {{EMPRESA}}

Mi nombre es {{RESPONSABLE}}, me encuentro ubicado en {{CIUDAD}}
y me comunico para solicitarles el certificado del periodo {{PERIODO}}.

Contacto: {{TELEFONO}}
```

### Importación de Excel

El sistema detecta automáticamente columnas y las mapea a variables:

| EMAIL | EMPRESA | RESPONSABLE | CIUDAD | CC | BCC |
|-------|---------|-------------|--------|-----|-----|
| contacto@google.com | Google Colombia | Ana Torres | Bogotá | finanzas@google.com | auditor@google.com |

- Valida columnas requeridas
- Ofrece crear variables faltantes
- Guarda como contactos internos (opcional)

## API Endpoints

### Autenticación
```
POST /api/v1/auth/login
POST /api/v1/auth/logout
GET  /api/v1/auth/me
```

### Variables Personalizadas
```
GET    /api/v1/custom-fields
POST   /api/v1/custom-fields
PUT    /api/v1/custom-fields/{uuid}
DELETE /api/v1/custom-fields/{uuid}
```

### Contactos
```
GET    /api/v1/contacts
POST   /api/v1/contacts
GET    /api/v1/contacts/{uuid}
PUT    /api/v1/contacts/{uuid}
DELETE /api/v1/contacts/{uuid}
POST   /api/v1/contacts/{uuid}/unsubscribe
```

### Listas
```
GET    /api/v1/lists
POST   /api/v1/lists
GET    /api/v1/lists/{uuid}/contacts
POST   /api/v1/lists/{uuid}/contacts/add
```

### Plantillas
```
GET    /api/v1/templates
POST   /api/v1/templates
POST   /api/v1/templates/{uuid}/preview
GET    /api/v1/templates/{uuid}/variables
```

### Campañas
```
GET    /api/v1/campaigns
POST   /api/v1/campaigns
POST   /api/v1/campaigns/{uuid}/upload-excel
POST   /api/v1/campaigns/{uuid}/process-excel
POST   /api/v1/campaigns/{uuid}/schedule
POST   /api/v1/campaigns/{uuid}/send
POST   /api/v1/campaigns/{uuid}/pause
POST   /api/v1/campaigns/{uuid}/cancel
GET    /api/v1/campaigns/{uuid}/stats
```

### Historial
```
GET    /api/v1/history
GET    /api/v1/history/summary
GET    /api/v1/history/{uuid}
POST   /api/v1/history/{uuid}/retry
```

## Comando Cron Master

Un único comando que ejecuta todas las tareas del sistema:

```bash
php artisan cron:master
```

**Opciones:**
- `--batch=100` - Número de emails a procesar por lote
- `--skip-cleanup` - Omitir tareas de limpieza
- `--verbose-log` - Habilitar logging detallado

**Tareas que ejecuta:**
1. Resetear contadores diarios de senders (si es necesario)
2. Activar campañas programadas
3. Liberar reservas colgadas en la cola
4. Procesar cola de emails
5. Actualizar estadísticas de campañas
6. Finalizar campañas completadas
7. Limpieza semanal (domingos 3:00 AM)

## Configuración del Cron

Agregar al crontab del servidor (una sola línea):

```bash
* * * * * cd /path/to/correos && php artisan cron:master >> /dev/null 2>&1
```

O usando el scheduler de Laravel:

```bash
* * * * * cd /path/to/correos && php artisan schedule:run >> /dev/null 2>&1
```

Los logs se guardan en `storage/logs/cron-master.log`

## Seguridad

El sistema implementa:

- **Sanitización de inputs**: Prevención de XSS
- **Encriptación de credenciales**: SMTP passwords y OAuth tokens
- **Rate limiting**: Por tenant y por endpoint
- **Headers de seguridad**: X-Frame-Options, CSP, HSTS
- **Validación de emails**: Formato y DNS
- **Aislamiento multi-tenant**: Scope global en queries

## Códigos de Error

| Código | Descripción |
|--------|-------------|
| `INVALID_RECIPIENT` | Destinatario inválido (550) |
| `RATE_LIMITED` | Límite de envío excedido |
| `DAILY_LIMIT_EXCEEDED` | Límite diario alcanzado |
| `SMTP_FAILURE` | Error de conexión SMTP |
| `INVALID_CREDENTIALS` | Credenciales inválidas |
| `BOUNCE_HARD` | Rebote permanente |
| `BOUNCE_SOFT` | Rebote temporal |

## Licencia

MIT License
