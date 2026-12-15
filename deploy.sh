#!/usr/bin/env bash
# Déploiement de gc-bernissart sur le VPS-2 (derrière le Caddy partagé).
# Usage, depuis la racine du projet sur le VPS :
#   ./deploy.sh            -> déploie la branche courante
#   ./deploy.sh main       -> bascule sur main puis déploie
set -euo pipefail

cd "$(dirname "$0")"

export COMPOSE_FILE=compose.vps.yaml
ENV_FILE=.env.docker.local
DC=(docker compose --env-file "$ENV_FILE")
CONSOLE=("${DC[@]}" run --rm --no-deps php php bin/console)
BRANCH="${1:-$(git rev-parse --abbrev-ref HEAD)}"

quiet() { grep -v '"channel":"deprecation"' || true; }

[ -f "$ENV_FILE" ] || { echo "ERREUR : $ENV_FILE introuvable."; exit 1; }

echo "==> Récupération du code ($BRANCH)"
git fetch origin
git checkout "$BRANCH"
git pull --ff-only origin "$BRANCH"
git log -1 --oneline

echo "==> Build de l'image"
"${DC[@]}" build --pull php

echo "==> Vérification des migrations"
set +e
"${CONSOLE[@]}" doctrine:migrations:up-to-date --no-interaction >/dev/null 2>&1
rc=$?
set -e

case $rc in
  0)
    echo "Base à jour, aucune migration."
    ;;
  1)
    echo "Des migrations sont en attente :"
    "${CONSOLE[@]}" doctrine:migrations:status 2>/dev/null | quiet
    read -r -p "Les appliquer maintenant ? [o/N] " answer
    if [[ "$answer" =~ ^[oOyY]$ ]]; then
      "${CONSOLE[@]}" doctrine:migrations:migrate --no-interaction 2>/dev/null | quiet
    else
      echo "Déploiement interrompu : le site n'a pas été redémarré."
      exit 1
    fi
    ;;
  *)
    echo "ERREUR : impossible de vérifier les migrations (connexion à la base ?)."
    "${CONSOLE[@]}" doctrine:migrations:status 2>&1 | quiet | tail -20
    exit 1
    ;;
esac

echo "==> Ajout des nouvelles images versionnées dans le volume (sans écraser l'existant)"
docker run --rm --entrypoint sh \
  -v gc-bernissart_images:/vol \
  gc-bernissart-php -c 'cp -Rn /app/public/images/. /vol/'

echo "==> Redémarrage"
"${DC[@]}" up -d --wait
"${DC[@]}" ps

echo "==> Contrôle HTTP interne"
code=$(docker run --rm --network proxy curlimages/curl -s -o /dev/null -w '%{http_code}' \
  -H 'Host: gc-bernissart.be' http://gc-bernissart-php/)
echo "Réponse de l'accueil : HTTP $code"
[ "$code" = "200" ] || { echo "ATTENTION : réponse inattendue, vérifie les logs."; exit 1; }

echo "==> Nettoyage des anciennes images"
docker image prune -f >/dev/null

echo "Déploiement terminé."
