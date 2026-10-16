FROM ubuntu:24.04

# git: aktualizacja kodu GUI-Generic przez skrypty generowane w Config\Version (uruchamiane przez gui-generic-builder.sh)
RUN apt-get update && apt-get install -y bash cron curl ca-certificates git logrotate less htop mc nano

RUN curl -fsSL https://get.docker.com -o get-docker.sh && sh get-docker.sh && rm get-docker.sh

COPY logrotate.conf /etc/logrotate.d/cron
COPY scripts /automation/scripts
COPY scripts/ggb-crontab /etc/cron.d/ggb-crontab

RUN chmod +x /automation/scripts/* \
  && crontab /etc/cron.d/ggb-crontab \
  && touch /var/log/cron.log \
  && mkdir -p /var/log/cron

EXPOSE 22

RUN apt-get -y autoremove \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*

RUN echo "alias arduino-cli='docker exec -it ggb_arduino_cli arduino-cli'" >> /root/.bashrc

WORKDIR /automation

CMD cron && chmod +x /automation/scripts/* && printenv > /etc/environment && tail -f /var/log/cron.log
