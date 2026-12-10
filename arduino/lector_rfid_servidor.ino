#include <SPI.h>
#include <MFRC522.h>
#include <Servo.h>
#include <Wire.h>
#include <LiquidCrystal_I2C.h>

#define SS_PIN 10
#define RST_PIN 9

const int PIN_LED_VERDE = 4;
const int PIN_LED_ROJO = 5;
const int PIN_SERVO = 6;
const int PIN_BUZZER = 7;

const char* UID_APROBADOS[] = {"8A6BEE8B"};
const int NUM_APROBADOS = sizeof(UID_APROBADOS) / sizeof(UID_APROBADOS[0]);

const MFRC522::PCD_RxGain GANANCIA_RX = MFRC522::RxGain_avg;
const int ANGULO_CERRADO = 80;
const int ANGULO_ABIERTO = 160;
const bool INVERTIR_SERVO = false;
const int PASO_SERVO = 1;
const unsigned long RETARDO_SERVO_MIN = 16;
const unsigned long RETARDO_SERVO_MAX = 48;

int anguloFisico(int angulo) {
  return INVERTIR_SERVO ? (180 - angulo) : angulo;
}
const unsigned long TIEMPO_ABIERTO = 3000;
const unsigned long PAUSA_MISMA_TARJETA = 2500;
const unsigned long ESPERA_RESPUESTA = 2500;

MFRC522 lector(SS_PIN, RST_PIN);
LiquidCrystal_I2C* lcd = nullptr;
Servo puerta;

String ultimoUid = "";
String comandoSerial = "";
unsigned long ultimaLectura = 0;
unsigned long ultimoResultado = 0;
bool mostrandoResultado = false;
bool puertaAbierta = false;
int contador = 0;

void iniciarPantalla() {
  Wire.begin();
  const uint8_t candidatas[] = {0x27, 0x3F, 0x26, 0x20, 0x38};
  uint8_t direccion = 0;
  for (uint8_t i = 0; i < sizeof(candidatas); i++) {
    Wire.beginTransmission(candidatas[i]);
    if (Wire.endTransmission() == 0) {
      direccion = candidatas[i];
      break;
    }
  }
  if (direccion == 0) {
    Serial.println(F("# AVISO: no se encontro la pantalla. Revise SDA (A4), SCL (A5), VCC y GND"));
    direccion = 0x27;
  } else {
    Serial.print(F("# Pantalla encontrada en 0x"));
    Serial.println(direccion, HEX);
  }
  lcd = new LiquidCrystal_I2C(direccion, 16, 2);
  lcd->init();
  lcd->backlight();
}

void mostrar(const String& linea1, const String& linea2 = "") {
  if (lcd == nullptr) return;
  lcd->clear();
  lcd->setCursor(0, 0);
  lcd->print(linea1.substring(0, 16));
  lcd->setCursor(0, 1);
  lcd->print(linea2.substring(0, 16));
}

String limitarTexto(const String& texto, int maximo) {
  if (texto.length() <= maximo) return texto;
  return texto.substring(0, maximo);
}

void pantallaEspera() {
  mostrar("Esperando", "tarjeta...");
}

void reiniciarPantalla() {
  if (lcd == nullptr) return;
  lcd->init();
  delay(50);
  lcd->backlight();
  delay(50);
}

void mostrarResultado(const String& titulo, const String& mensaje) {
  reiniciarPantalla();
  mostrar(titulo, mensaje);
  delay(80);
  mostrar(titulo, mensaje);
  ultimoResultado = millis();
  mostrandoResultado = true;
}

void pitido(int ms) {
  digitalWrite(PIN_BUZZER, HIGH);
  delay(ms);
  digitalWrite(PIN_BUZZER, LOW);
}

unsigned long retardoSuave(int angulo, int desde, int hasta) {
  int total = hasta - desde;
  if (total < 0) total = -total;
  int recorrido = angulo - desde;
  if (recorrido < 0) recorrido = -recorrido;
  if (total == 0) return RETARDO_SERVO_MAX;
  float t = (float) recorrido / (float) total;
  float borde = (t < 0.5f) ? t : (1.0f - t);
  float factor = borde / 0.5f;
  factor = factor * factor * (3.0f - 2.0f * factor);
  return RETARDO_SERVO_MAX - (unsigned long) ((RETARDO_SERVO_MAX - RETARDO_SERVO_MIN) * factor);
}

void moverServo(int desde, int hasta) {
  int paso = (hasta >= desde) ? PASO_SERVO : -PASO_SERVO;
  for (int angulo = desde; angulo != hasta; angulo += paso) {
    puerta.write(anguloFisico(angulo));
    delay(retardoSuave(angulo, desde, hasta));
  }
  puerta.write(anguloFisico(hasta));
  delay(50);
}

void abrirPuerta() {
  puerta.attach(PIN_SERVO);
  moverServo(ANGULO_CERRADO, ANGULO_ABIERTO);
  puertaAbierta = true;
}

void cerrarPuerta() {
  if (!puertaAbierta) return;
  moverServo(ANGULO_ABIERTO, ANGULO_CERRADO);
  puerta.detach();
  puertaAbierta = false;
}

void finalizarAcceso() {
  cerrarPuerta();
  digitalWrite(PIN_LED_VERDE, LOW);
  digitalWrite(PIN_LED_ROJO, LOW);
}

void aceptada(const String& mensaje) {
  digitalWrite(PIN_LED_ROJO, LOW);
  digitalWrite(PIN_LED_VERDE, HIGH);
  mostrarResultado("ACEPTADA", mensaje);
  pitido(150);
  delay(1200);
  abrirPuerta();
  delay(TIEMPO_ABIERTO);
  mostrarResultado("BIENVENIDO", limitarTexto(mensaje, 16));
}

void rechazada(const String& mensaje) {
  finalizarAcceso();
  digitalWrite(PIN_LED_ROJO, HIGH);
  mostrarResultado("RECHAZADA", mensaje);
  pitido(700);
}

void iniciarLector() {
  lector.PCD_Init();
  delay(50);
  lector.PCD_AntennaOn();
  lector.PCD_SetAntennaGain(GANANCIA_RX);
  byte version = lector.PCD_ReadRegister(MFRC522::VersionReg);
  Serial.print(F("# MFRC522 version: 0x"));
  Serial.println(version, HEX);
}

String leerUid() {
  String uid = "";
  for (byte i = 0; i < lector.uid.size; i++) {
    if (lector.uid.uidByte[i] < 0x10) uid += "0";
    uid += String(lector.uid.uidByte[i], HEX);
  }
  uid.toUpperCase();
  return uid;
}

bool hayTarjeta() {
  lector.PCD_WriteRegister(MFRC522::TxModeReg, 0x00);
  lector.PCD_WriteRegister(MFRC522::RxModeReg, 0x00);
  lector.PCD_WriteRegister(MFRC522::ModWidthReg, 0x26);
  byte atqa[2];
  byte atqaTam = sizeof(atqa);
  MFRC522::StatusCode estado = lector.PICC_WakeupA(atqa, &atqaTam);
  return (estado == MFRC522::STATUS_OK || estado == MFRC522::STATUS_COLLISION);
}

bool estaAprobada(const String& uid) {
  for (int i = 0; i < NUM_APROBADOS; i++) {
    if (uid == UID_APROBADOS[i]) return true;
  }
  return false;
}

String esperarRespuesta() {
  unsigned long inicio = millis();
  String respuesta = "";
  while (millis() - inicio < ESPERA_RESPUESTA) {
    while (Serial.available() > 0) {
      char c = (char) Serial.read();
      if (c == '\n') {
        if (respuesta.length() > 0) return respuesta;
        respuesta = "";
      } else if (c != '\r') {
        respuesta += c;
      }
    }
  }
  return "";
}

void procesar(const String& uid) {
  contador++;
  Serial.println(F("-----------------------------------"));
  Serial.print(F("Lectura numero "));
  Serial.println(contador);
  Serial.print(F("UID (con espacios): "));
  String conEspacios = "";
  for (unsigned int i = 0; i < uid.length(); i += 2) {
    if (i > 0) conEspacios += " ";
    conEspacios += uid.substring(i, (i + 2 < uid.length()) ? i + 2 : uid.length());
  }
  Serial.println(conEspacios);
  Serial.print(F("UID para la base de datos: "));
  Serial.println(uid);
  Serial.print(F("Tipo: "));
  Serial.println(MFRC522::PICC_GetTypeName(MFRC522::PICC_GetType(lector.uid.sak)));

  while (Serial.available() > 0) Serial.read();
  Serial.print(F("UID:"));
  Serial.println(uid);

  String respuesta = esperarRespuesta();
  if (respuesta.startsWith("OK|")) {
    Serial.print(F("# Acceso permitido: "));
    Serial.println(respuesta.substring(3));
    aceptada(respuesta.substring(3));
  } else if (respuesta.startsWith("NO|")) {
    Serial.print(F("# Acceso denegado: "));
    Serial.println(respuesta.substring(3));
    rechazada(respuesta.substring(3));
  } else {
    Serial.println(F("# Sin respuesta del puente, usando lista local"));
    if (estaAprobada(uid)) aceptada("MODO LOCAL");
    else rechazada("Sin servidor");
  }
}

void setup() {
  Serial.begin(9600);
  pinMode(PIN_LED_VERDE, OUTPUT);
  pinMode(PIN_LED_ROJO, OUTPUT);
  pinMode(PIN_BUZZER, OUTPUT);
  digitalWrite(PIN_BUZZER, LOW);

  puerta.attach(PIN_SERVO);
  puerta.write(anguloFisico(ANGULO_CERRADO));
  delay(300);
  puerta.detach();

  digitalWrite(PIN_LED_VERDE, HIGH);
  delay(300);
  digitalWrite(PIN_LED_VERDE, LOW);
  digitalWrite(PIN_LED_ROJO, HIGH);
  delay(300);
  digitalWrite(PIN_LED_ROJO, LOW);
  pitido(80);

  iniciarPantalla();
  mostrar("Iniciando...", "RFID + BD");

  SPI.begin();
  delay(100);
  iniciarLector();

  Serial.println(F("Acerque una tarjeta o llavero RFID..."));
  pantallaEspera();
}

void loop() {
  while (Serial.available() > 0) {
    char c = (char) Serial.read();
    if (c == '\n') {
      comandoSerial.trim();
      if (comandoSerial.startsWith("TEST:")) {
        String uidPrueba = comandoSerial.substring(5);
        uidPrueba.toUpperCase();
        uidPrueba.replace(" ", "");
        if (uidPrueba.length() > 0) {
          procesar(uidPrueba);
          ultimoUid = uidPrueba;
          ultimaLectura = millis();
        }
      }
      comandoSerial = "";
    } else if (c != '\r' && comandoSerial.length() < 32) {
      comandoSerial += c;
    }
  }

  if (mostrandoResultado && millis() - ultimoResultado > 4000) {
    mostrandoResultado = false;
    finalizarAcceso();
    pantallaEspera();
  }

  if (!hayTarjeta()) {
    delay(10);
    return;
  }
  bool leida = false;
  for (int intento = 0; intento < 3 && !leida; intento++) {
    MFRC522::StatusCode estado = lector.PICC_Select(&lector.uid, 0);
    if (estado == MFRC522::STATUS_OK) {
      leida = true;
    } else {
      lector.PICC_HaltA();
      delay(20);
      hayTarjeta();
    }
  }
  if (!leida) {
    delay(50);
    return;
  }

  String uid = leerUid();
  lector.PICC_HaltA();
  lector.PCD_StopCrypto1();

  if (uid == ultimoUid && millis() - ultimaLectura < PAUSA_MISMA_TARJETA) {
    ultimaLectura = millis();
    return;
  }

  procesar(uid);
  ultimoUid = uid;
  ultimaLectura = millis();
}
