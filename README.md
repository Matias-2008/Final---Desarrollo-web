# Final - Desarrollo Web

Sistema de control de acceso con RFID para la feria de proyectos.

## Descripcion
Panel web + base de datos MariaDB + puente en Python + lector RFID con Arduino UNO.
El lector (RC522) envia el UID de la tarjeta al puente, el puente valida el acceso
contra la base de datos y registra cada lectura (permitido/denegado). El panel web
muestra los accesos, el estado y un footer informativo del equipo.

## Integrantes
- Matias Manuel Guerrero Acuna
- Gonzalo Fernando Barrientos Lopez

## Arquitectura
```
Arduino UNO + RC522 + LCD + LEDs + servo
              |
          (USB serial)
              |
      puente_servidor.py  --->  MariaDB (proyecto_acceso)
              |
      publica lecturas (HTTP)  --->  registrar.php  --->  MariaDB en InfinityFree
                                                     |
                                             index.php (panel web)
```

## Estructura del repositorio
- `arduino/` - sketches del lector RFID (servidor y version serial simple).
- `python/` - puente que lee el puerto serial y escribe en la base de datos.
- `scripts/` - arranque y parada del sistema en Windows.
- `web-local/` - panel y API que corren contra la base local/Tailscale.
- `web-nube/` - version desplegada en InfinityFree (panel, API, `registrar.php`, visor `codigo.html`).
- `db/` - esquema SQL de la base de datos.
- `docs/` - configuracion, informe y explicacion del codigo.
- `img/` - fotos del equipo usadas en el footer.

## Demo
- Panel desplegado: https://matias-guerrero.infinityfreeapp.com/
- Visor de todo el codigo: https://matias-guerrero.infinityfreeapp.com/codigo.html

## Nota de seguridad
Las contrasenas, tokens e IP privada fueron reemplazados por marcadores
(`<CLAVE_BD>`, `<TOKEN_NUBE>`, `<IP_TAILSCALE>`). Para ejecutar el proyecto hay que
colocar los valores reales en el archivo de configuracion correspondiente.

## Tecnologias
Arduino (C++), RC522, LCD I2C, Python (pyserial, requests, pycryptodome), PHP, MariaDB/MySQL, HTML/CSS/JS.
