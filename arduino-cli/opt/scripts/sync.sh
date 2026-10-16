#!/bin/bash

if [ -d /app_data/github/gg/partitions ]; then
  cp /app_data/github/gg/partitions/*.csv /root/.arduino15/packages/esp32/hardware/esp32/${ESP32_VERSION}/tools/partitions/
fi
