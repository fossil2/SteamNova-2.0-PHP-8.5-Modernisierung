#!/bin/bash

set -e
cd "$HOME/SteamNova-2.0-PHP85"

trap 'read -r -p "Zum Schliessen Enter druecken..."' EXIT

echo "SteamNova 2.0 wird beendet..."

if systemctl is-active --quiet docker.service; then
    sudo docker compose stop

    if [ -z "$(sudo docker ps -q)" ]; then
        sudo systemctl stop docker.socket docker.service containerd.service
    else
        echo "Andere Docker-Container laufen noch."
        echo "Docker bleibt deshalb eingeschaltet."
    fi
fi

echo ""
echo "SteamNova 2.0 wurde beendet."
echo "Alle Daten bleiben erhalten."
