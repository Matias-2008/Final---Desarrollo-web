"""
Puente entre el Arduino y la base de datos MariaDB remota (principal).

Lee "UID:XXXXXXXX" que envia el Arduino por USB, consulta la base de datos,
guarda el intento en la tabla accesos y responde al Arduino:
    OK|Nombre Apellido   -> acceso permitido
    NO|motivo            -> acceso denegado

Instalar una sola vez (en PowerShell):
    pip install pyserial mysql-connector-python requests pycryptodome

Antes de ejecutarlo:
  - Cierra el Monitor Serie del Arduino IDE (si no, el puerto esta ocupado).
  - Tailscale debe estar conectado en la Legion.
  - Si el remoto falla, se usa automaticamente la base local como respaldo.
"""
import os
import re
import json
import time
import threading
import unicodedata
from urllib.parse import urlparse

import mysql.connector
import serial

# Sincronizacion con la web en la nube (opcional: si faltan librerias, se desactiva)
try:
    import requests
    from Crypto.Cipher import AES
except Exception:
    requests = None
    AES = None

# ---------- AJUSTES ----------
PUERTO = "COM3"                    # puerto del Arduino (Administrador de dispositivos)
BAUDIOS = 9600
DB_HOST = "<IP_TAILSCALE>"         # MariaDB remota por Tailscale (principal)
DB_PORT = 3306
DB_NAME = "proyecto_acceso"
DB_USER = "puente"
DB_PASS = os.environ.get("DB_PASS", "<CLAVE_BD>")
DB_HOST_LOCAL = "127.0.0.1"        # respaldo: MySQL local de esta laptop
DB_USER_LOCAL = "root"
DB_PASS_LOCAL = ""
ID_LECTOR = 1                      # "Puerta principal" en la tabla lectores

# ---------- Sincronizacion con la web en la nube (InfinityFree) ----------
NUBE_URL = "https://matias-guerrero.infinityfreeapp.com/"
NUBE_TOKEN = "<TOKEN_NUBE>"


def sin_tildes(texto: str) -> str:
    """La pantalla LCD no muestra tildes ni la letra enie."""
    return unicodedata.normalize("NFKD", texto).encode("ascii", "ignore").decode("ascii")


def conectar():
    try:
        return mysql.connector.connect(
            host=DB_HOST,
            port=DB_PORT,
            user=DB_USER,
            password=DB_PASS,
            database=DB_NAME,
            connection_timeout=1,
        )
    except mysql.connector.Error:
        return mysql.connector.connect(
            host=DB_HOST_LOCAL,
            port=DB_PORT,
            user=DB_USER_LOCAL,
            password=DB_PASS_LOCAL,
            database=DB_NAME,
            connection_timeout=1,
        )


# ---------- Envio a la web en la nube ----------
class Nube:
    """Publica cada lectura en la web de InfinityFree via HTTP.

    InfinityFree protege el sitio con un reto anti-bot (aes.js); aqui se
    resuelve una vez y se reutiliza la cookie de sesion.
    """

    def __init__(self, base_url: str, token: str):
        self.base = base_url.rstrip("/") + "/"
        self.token = token
        self.dominio = urlparse(self.base).hostname
        self._preparado = False
        self.sesion = requests.Session()
        self.sesion.headers.update({
            "User-Agent": ("Mozilla/5.0 (Windows NT 10.0; Win64; x64) "
                           "AppleWebKit/537.36 (KHTML, like Gecko) "
                           "Chrome/120.0 Safari/537.36"),
            "Referer": self.base,
        })

    def _resolver_reto(self, html: str):
        a = re.search(r'a=toNumbers\("([0-9a-fA-F]+)"\)', html).group(1)
        b = re.search(r'b=toNumbers\("([0-9a-fA-F]+)"\)', html).group(1)
        c = re.search(r'c=toNumbers\("([0-9a-fA-F]+)"\)', html).group(1)
        clave = bytes.fromhex(a)
        iv = bytes.fromhex(b)
        cifrado = bytes.fromhex(c)
        valor = AES.new(clave, AES.MODE_CBC, iv).decrypt(cifrado).hex()
        self.sesion.cookies.set("__test", valor, domain=self.dominio, path="/")

    def _preparar(self):
        """Abre una sesion valida resolviendo el reto anti-bot (como un navegador)."""
        r = self.sesion.get(self.base, timeout=15)
        if "toNumbers" in r.text and "aes.js" in r.text:
            self._resolver_reto(r.text)
            self.sesion.get(self.base + "?i=1", timeout=15)
        self._preparado = True

    def publicar(self, registro: dict) -> dict:
        url = self.base + "registrar.php"
        if not self._preparado:
            try:
                self._preparar()
            except Exception as error:
                return {"ok": False, "error": "preparar: " + str(error)}
        for _ in range(3):
            try:
                r = self.sesion.post(url, json=registro,
                                     headers={"X-Token": self.token}, timeout=15)
            except Exception as error:
                return {"ok": False, "error": str(error)}
            if "toNumbers" in r.text and "aes.js" in r.text:
                try:
                    self._resolver_reto(r.text)
                    self.sesion.get(self.base + "?i=1", timeout=15)
                except Exception as error:
                    return {"ok": False, "error": "reto: " + str(error)}
                continue
            try:
                return r.json()
            except Exception:
                return {"ok": False, "error": "respuesta no JSON",
                        "status": r.status_code, "raw": r.text[:120]}
        return {"ok": False, "error": "reto no resuelto"}


NUBE = Nube(NUBE_URL, NUBE_TOKEN) if requests is not None else None
_candado_nube = threading.Lock()


def publicar_nube(registro: dict):
    if NUBE is None:
        return
    with _candado_nube:
        try:
            resultado = NUBE.publicar(registro)
            if resultado.get("ok"):
                print(f"   Nube: guardado (id {resultado.get('id_acceso')})", flush=True)
            else:
                print(f"   Nube: no guardado -> {resultado.get('error')}", flush=True)
        except Exception as error:
            print("   Nube: error", error, flush=True)


def decidir(uid: str):
    """Consulta la base de datos, registra el intento y devuelve (permitido, mensaje)."""
    cnx = conectar()
    try:
        cur = cnx.cursor()
        cur.execute(
            """
            SELECT t.id_tarjeta, t.estado, u.nombres, u.apellidos, u.activo
            FROM tarjetas t
            JOIN usuarios u ON u.id_usuario = t.id_usuario
            WHERE t.uid = %s
            """,
            (uid,),
        )
        fila = cur.fetchone()

        id_tarjeta = None
        if fila is None:
            permitido, mensaje, motivo = False, "No registrada", "tarjeta no registrada"
        else:
            id_tarjeta, estado, nombres, apellidos, activo = fila
            if estado != "activa":
                permitido, mensaje, motivo = False, f"Tarjeta {estado}", f"tarjeta {estado}"
            elif not activo:
                permitido, mensaje, motivo = False, "Usuario inactivo", "usuario inactivo"
            else:
                permitido = True
                mensaje = sin_tildes(f"{nombres} {apellidos}")
                motivo = "tarjeta activa"

        nombre_guardado = sin_tildes(mensaje).upper()[:64]
        resultado = "permitido" if permitido else "denegado"
        cur.execute(
            """
            INSERT INTO accesos (uid_leido, id_tarjeta, id_lector, resultado, motivo, nombre_usuario)
            VALUES (%s, %s, %s, %s, %s, %s)
            """,
            (
                uid,
                id_tarjeta,
                ID_LECTOR,
                resultado,
                motivo,
                nombre_guardado,
            ),
        )
        cnx.commit()

        # Replicar la lectura en la web en la nube (sin retrasar la respuesta al Arduino)
        fecha = None
        try:
            cur.execute(
                "SELECT DATE_FORMAT(fecha_hora, '%%Y-%%m-%%d %%H:%%i:%%s') "
                "FROM accesos WHERE id_acceso = %s",
                (cur.lastrowid,),
            )
            fila_fecha = cur.fetchone()
            if fila_fecha:
                fecha = fila_fecha[0]
        except Exception:
            fecha = None

        registro = {
            "uid_leido": uid,
            "id_tarjeta": id_tarjeta,
            "id_lector": ID_LECTOR,
            "fecha_hora": fecha,
            "resultado": resultado,
            "motivo": motivo,
            "nombre_usuario": nombre_guardado,
        }
        threading.Thread(target=publicar_nube, args=(registro,), daemon=True).start()
        return permitido, mensaje
    finally:
        cnx.close()


def abrir_arduino():
    """Espera a que el Arduino este conectado y abre el puerto."""
    avisado = False
    while True:
        try:
            return serial.Serial(PUERTO, BAUDIOS, timeout=1)
        except serial.SerialException:
            if not avisado:
                print(f"Esperando {PUERTO}... conecta el Arduino.", flush=True)
                avisado = True
            time.sleep(2)


def procesar(arduino):
    time.sleep(2)  # el Arduino se reinicia al abrir el puerto
    print("Esperando tarjetas. Pulsa Ctrl+C para salir.", flush=True)
    while True:
        linea = arduino.readline().decode("utf-8", errors="ignore").strip()
        if not linea:
            continue
        if not linea.startswith("UID:"):
            print(linea, flush=True)  # mensajes de depuracion del Arduino
            continue

        uid = linea[4:].replace(" ", "").strip().upper()
        try:
            permitido, mensaje = decidir(uid)
            respuesta = ("OK|" if permitido else "NO|") + mensaje
        except Exception as error:
            print("Error con la base de datos:", error, flush=True)
            respuesta = "NO|Error de servidor"

        print(f"{uid} -> {respuesta}", flush=True)
        arduino.write((respuesta + "\n").encode("ascii", errors="ignore"))


def main():
    while True:
        try:
            arduino = abrir_arduino()
            with arduino:
                procesar(arduino)
        except serial.SerialException as error:
            print("Arduino desconectado:", error, "Reintentando...", flush=True)
            time.sleep(2)


if __name__ == "__main__":
    try:
        main()
    except KeyboardInterrupt:
        print("\nPrograma detenido.")

