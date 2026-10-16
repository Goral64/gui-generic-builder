FROM ubuntu:24.04

RUN apt-get update && apt-get install -y python3 python3-pip python3-venv less htop mc nano

RUN python3 -m venv /opt/venv
ENV PATH="/opt/venv/bin:$PATH"

RUN pip install -U platformio

RUN apt-get -y autoremove \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*

WORKDIR /platformio

CMD ["tail", "-f", "/dev/null"]
