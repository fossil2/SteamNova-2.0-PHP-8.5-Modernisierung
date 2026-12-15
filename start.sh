#!/bin/bash

set -e
cd "$HOME/SteamNova-2.0-PHP85"

trap 'read -r -p "Zum Schliessen Enter druecken..."' EXIT

echo "SteamNova 2.0 wird gestartet..."

sudo systemctl start docker
sudo docker compose up -d
sudo docker compose ps

echo ""
echo "SteamNova 2.0 wurde gestartet."
