FROM ubuntu:24.04

ARG ESP8266_VERSION
ARG ESP32_VERSION
ARG ARDUINO_VERSION

ENV ESP8266_VERSION=${ESP8266_VERSION}
ENV ESP32_VERSION=${ESP32_VERSION}
ENV ARDUINO_VERSION=${ARDUINO_VERSION}

RUN apt-get update \
    && apt-get install -yy --no-install-recommends curl unzip arduino \
    less htop mc nano

# Konfiguracja poza /root/.arduino15 — katalog danych jest wolumenem (arduino_data), a konfiguracja ma nadążać za repozytorium
COPY cli-config.yml /etc/arduino-cli.yaml
ENV ARDUINO_CONFIG_FILE=/etc/arduino-cli.yaml

# Program arduino-cli w obrazie; wersję wybraną w panelu instaluje scheduler w tym samym miejscu i przywraca ją
# po odtworzeniu kontenera (rdzenie są na wolumenie arduino_data — przy pierwszym utworzeniu z zawartości obrazu).
RUN curl -fsSL https://raw.githubusercontent.com/arduino/arduino-cli/master/install.sh | BINDIR=/usr/local/bin sh -s ${ARDUINO_VERSION}

RUN arduino-cli lib update-index \
#		&&arduino-cli lib install \
#		"Adafruit BME280 Library" \
#		"Adafruit Si7021 Library" \
#		"Adafruit Unified Sensor" \
#		"ClosedCube SHT31D" \
#		"DallasTemperature" \
#		"DHT sensor library" \
#		"DoubleResetDetector" \
#		"HLW8012" \
#		"OneWire" \
		&& arduino-cli core update-index \
		&& arduino-cli core install esp8266:esp8266@${ESP8266_VERSION} \
		&& arduino-cli core install esp32:esp32@${ESP32_VERSION}

RUN apt-get install -yy --no-install-recommends python3-pip python3-venv

RUN python3 -m venv /opt/venv
ENV PATH="/opt/venv/bin:$PATH"

RUN ln -s /usr/bin/python3 /usr/bin/python \
	&& pip install pyserial

RUN apt-get -y autoremove \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*

RUN mkdir -p /arduino-cli
COPY ./opt/ /arduino-cli/
RUN chmod -R +x /arduino-cli/scripts/*.sh

WORKDIR /arduino-cli

CMD ["tail", "-f", "/dev/null"]
