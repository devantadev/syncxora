# SyncXora

Plugin GLPI para sincronizar datos desde bases de datos externas hacia itemtypes nativos de GLPI.

**Desarrollado por [Devanta](https://github.com/devantadev)** · Licencia GPLv3

## Características

- Conexiones multi-motor (MySQL/MariaDB, PostgreSQL, SQL Server)
- Consultas SQL nativas de solo lectura con preview tipado
- Mapeo de campos externos → campos GLPI con detección de duplicados
- Sincronización manual y automática (CronTask nativo de GLPI)
- Histórico en pestaña dedicada dentro del recurso GLPI
- Registro en el historial nativo del itemtype

## Requisitos

- GLPI 10.0.x
- PHP >= 8.1
- Extensiones PDO según el motor usado (`pdo_mysql`, `pdo_pgsql`, `pdo_sqlsrv`)

## Instalación

1. Copia la carpeta `syncxora` en `plugins/` de tu instalación GLPI.
2. En **Configuración → Plugins**, instala y activa **SyncXora**.
3. Asigna derechos en **Administración → Perfiles**.
4. Accede desde **Configuración → SyncXora**.

## Uso rápido

1. Crea una **conexión** y pruébala.
2. Define una **query** SELECT y previsualiza columnas/tipos.
3. Configura el **mapeo** hacia un itemtype GLPI y el campo de deduplicación.
4. Ejecuta **Sincronizar ahora** o activa el cron del mapping.

## Enlaces

- Repositorio: https://github.com/devantadev/syncxora
- Autor: https://github.com/devantadev
