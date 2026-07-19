# Milident - Sistema de Clinica Dental

Proyecto academico de modelado y prototipado para la clinica dental Milident.

## Modulos principales

- Gestion de citas odontologicas.
- Gestion de historial clinico.
- Gestion de inventario y abastecimiento.
- Gestion financiera y cobranza.

## Requisitos para ejecutarlo localmente

- XAMPP con Apache y MySQL activos.
- PHP incluido en XAMPP.
- MySQL/MariaDB.

## Instalacion local

1. Copiar el proyecto en `C:\xampp\htdocs\clinica_dental`.
2. Crear o importar la base de datos desde `database/milident.sql`.
3. Verificar en `config.php` que la conexion use:
   - Base de datos: `milident`
   - Usuario: `root`
   - Contrasena: vacia
4. Abrir en el navegador:

```text
http://localhost/clinica_dental/
```

## Accesos de prueba

El sistema crea usuarios demo desde `config.php` si no existen. Algunos accesos usados durante el prototipo son:

- Recepcionista: `recepcionista` / `recepcionista123`
- Paciente: `paciente` / `paciente123`

## Nota

GitHub permite revisar el codigo y los prototipos del sistema. Para ejecutarlo funcionando se necesita un entorno con PHP y MySQL, como XAMPP.
