#!/bin/bash
# Branche les emails du jeu sur une boîte OVH. Le mot de passe est demandé ici, vérifié auprès d'OVH,
# puis écrit dans le .env du serveur (hors git). Il ne s'affiche jamais.
set -euo pipefail
ENV_FILE="${1:-$HOME/sites/bataille-navale/deploy/.env}"
HOTE=smtp.mail.ovh.net
read -rp "Adresse de la boîte (ex. bonjour@flotteinvincible.fr) : " ADRESSE
read -rsp "Mot de passe de la boîte (rien ne s'affiche, c'est normal) : " PASSE; echo
[[ "$ADRESSE" == *@*.* && -n "$PASSE" ]] || { echo "Adresse ou mot de passe vide. Rien n'est changé."; exit 1; }
[[ "$PASSE" != *\'* ]] || { echo "Le mot de passe ne doit pas contenir d'apostrophe. Rien n'est changé."; exit 1; }

P=${PASSE//\\/\\\\}; P=${P//\"/\\\"}
if ! printf 'user = "%s:%s"\n' "$ADRESSE" "$P" | curl -sS -m 20 -K - -X NOOP "smtps://$HOTE:465" >/dev/null; then
  echo "OVH refuse cette adresse ou ce mot de passe. Rien n'est changé."; exit 1
fi

umask 077
NOUVEAU=$(mktemp)
grep -v '^MAIL_' "$ENV_FILE" > "$NOUVEAU"
cat >> "$NOUVEAU" <<FIN
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=$HOTE
MAIL_PORT=465
MAIL_USERNAME=$ADRESSE
MAIL_PASSWORD='$PASSE'
MAIL_FROM_ADDRESS=$ADRESSE
MAIL_FROM_NAME="Bataille Navale"
FIN
cat "$NOUVEAU" > "$ENV_FILE"; rm "$NOUVEAU"
echo "C'est bon : OVH accepte la boîte et le réglage est enregistré. Dis-le à Claude, il publie."
