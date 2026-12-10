#include <SPI.h>
#include <MFRC522.h>

#define SS_PIN 10
#define RST_PIN 9

const unsigned long PAUSA_MISMA_TARJETA = 1500;
const unsigned long ESPERA_RESPUESTA = 2000;

MFRC522 lector(SS_PIN, RST_PIN);

unsigned long ultimaRevision = 0;
unsigned long ultimaLectura = 0;
String ultimoUid = "";
bool lectorOk = false;
int contador = 0;

bool lectorResponde() {
  byte version = lector.PCD_ReadRegister(MFRC522::VersionReg);
  return !(version == 0x00 || version == 0xFF);
}

void iniciarLector() {
  lector.PCD_Init();
  delay(50);
  lector.PCD_AntennaOn();
  lectorOk = lectorResponde();
  if (lectorOk) {
    Serial.println(F("# Lector OK"));
  } else {
    Serial.println(F("# AVISO: el lector no responde. Revise cables, soldaduras y 3.3V"));
  }
}

String uidTexto(bool conEspacios) {
  String uid = "";
  for (byte i = 0; i < lector.uid.size; i++) {
    if (lector.uid.uidByte[i] < 0x10) uid += "0";
    uid += String(lector.uid.uidByte[i], HEX);
    if (conEspacios && i < lector.uid.size - 1) uid += " ";
  }
  uid.toUpperCase();
  return uid;
}

void esperarRespuesta() {
  unsigned long inicio = millis();
  String respuesta = "";
  while (millis() - inicio < ESPERA_RESPUESTA) {
    while (Serial.available() > 0) {
      char c = (char) Serial.read();
      if (c == '\n') {
        if (respuesta.length() > 0) {
          if (respuesta.startsWith("OK|")) {
            Serial.print(F("# Acceso permitido: "));
            Serial.println(respuesta.substring(3));
          } else if (respuesta.startsWith("NO|")) {
            Serial.print(F("# Acceso denegado: "));
            Serial.println(respuesta.substring(3));
          } else {
            Serial.print(F("# Respuesta: "));
            Serial.println(respuesta);
          }
        }
        return;
      }
      if (c != '\r') respuesta += c;
    }
  }
}

void setup() {
  Serial.begin(9600);
  SPI.begin();
  iniciarLector();
  Serial.println(F("Acerque una tarjeta o llavero RFID..."));
}

void loop() {
  if (millis() - ultimaRevision > 3000) {
    ultimaRevision = millis();
    if (!lectorResponde()) {
      Serial.println(F("# El lector dejo de responder, reintentando..."));
      iniciarLector();
    } else if (!lectorOk) {
      lectorOk = true;
      Serial.println(F("# Lector OK de nuevo"));
    }
  }

  byte atqa[2];
  byte atqaTam = sizeof(atqa);
  MFRC522::StatusCode estado = lector.PICC_WakeupA(atqa, &atqaTam);
  if (estado != MFRC522::STATUS_OK && estado != MFRC522::STATUS_COLLISION) {
    delay(30);
    return;
  }

  if (!lector.PICC_ReadCardSerial()) {
    return;
  }

  String uid = uidTexto(false);
  if (uid == ultimoUid && millis() - ultimaLectura < PAUSA_MISMA_TARJETA) {
    lector.PICC_HaltA();
    ultimaLectura = millis();
    return;
  }

  ultimoUid = uid;
  ultimaLectura = millis();
  contador++;

  Serial.println(F("-----------------------------------"));
  Serial.print(F("Lectura numero "));
  Serial.println(contador);
  Serial.print(F("UID (con espacios): "));
  Serial.println(uidTexto(true));
  Serial.print(F("UID para la base de datos: "));
  Serial.println(uid);
  Serial.print(F("Tipo: "));
  Serial.println(MFRC522::PICC_GetTypeName(MFRC522::PICC_GetType(lector.uid.sak)));
  Serial.print(F("UID:"));
  Serial.println(uid);

  lector.PICC_HaltA();
  lector.PCD_StopCrypto1();
  esperarRespuesta();
  ultimaLectura = millis();
}
