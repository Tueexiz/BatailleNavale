#!/bin/bash
# Fabrique tous les modèles (version détaillée, et version légère pour les navires), deux à la fois.
# Usage, depuis la racine du projet : bash scripts/blender/tout.sh [modele...]
BLENDER="${BLENDER:-/c/Program Files/Blender Foundation/Blender 5.2/blender.exe}"
cd "$(dirname "$0")/../.." || exit 1
export PYTHONDONTWRITEBYTECODE=1

fabriquer() {
    journal=$("$BLENDER" --background --factory-startup --python-exit-code 1 --python scripts/blender/flotte.py -- "$@" 2>&1) \
        || { echo "ECHEC $*"; echo "$journal" | tail -12; return 1; }
    echo "$journal" | grep '^OK'
}

[ $# -eq 0 ] && set -- porte-avions cuirasse croiseur sous-marin torpilleur mistral tempete abysse colosse titan cale caisse avion dauphin naufrage
for modele in "$@"; do
    fabriquer "$modele" &
    case "$modele" in cale | caisse | avion | dauphin | naufrage) ;; *) fabriquer "$modele" --leger & ;; esac
    while [ "$(jobs -rp | wc -l)" -ge 2 ]; do wait -n; done
done
wait
