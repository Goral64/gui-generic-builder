FROM ubuntu:24.04

# git — skrypt firmware patch_supla_device.py (extra_scripts) nakłada łatki przez git apply
RUN apt-get update && apt-get install -y git python3 python3-pip python3-venv less htop mc nano

RUN python3 -m venv /opt/venv
ENV PATH="/opt/venv/bin:$PATH"

# Platforma pioarduino 55.03.x wymaga PlatformIO Core >= 6.2.0
RUN pip install platformio==6.2.0

RUN apt-get -y autoremove \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*

WORKDIR /platformio

CMD ["tail", "-f", "/dev/null"]
