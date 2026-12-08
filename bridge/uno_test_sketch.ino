/*
  Smart Flood Detection System - Arduino UNO Test Sketch
  Reads a single analog water sensor on pin A0 and outputs:
    LEVEL:<meters>
  every 3 seconds over USB Serial at 9600 baud.
*/

const int WATER_SENSOR_PIN = A0;
const unsigned long SAMPLE_INTERVAL_MS = 3000;

void setup() {
  Serial.begin(9600);
}

void loop() {
  int rawValue = analogRead(WATER_SENSOR_PIN); // 0 to 1023 on Arduino UNO (10-bit ADC)

  /*
    Calibration Guide:
    - Measure rawValue when sensor is completely dry (e.g., DRY_RAW = 0)
      and when submerged to your max test height (e.g., WET_RAW = 700).
    - Adjust MAX_METERS (5.00 m default) to match your scale or tank height.
    Example linear mapping:
      float waterLevelM = (rawValue / 1023.0) * 5.00;
  */
  float waterLevelM = (rawValue / 1023.0) * 5.00;
  if (waterLevelM < 0.0) waterLevelM = 0.0;
  if (waterLevelM > 5.0) waterLevelM = 5.0;

  Serial.print("LEVEL:");
  Serial.println(waterLevelM, 2);

  delay(SAMPLE_INTERVAL_MS);
}
