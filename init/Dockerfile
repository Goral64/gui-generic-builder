FROM ubuntu:24.04

RUN apt-get update && apt-get install -y bash less htop mc nano

RUN apt-get -y autoremove \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*

COPY scripts /scripts

WORKDIR /automation

CMD chmod +x /scripts/* && /scripts/init.sh
