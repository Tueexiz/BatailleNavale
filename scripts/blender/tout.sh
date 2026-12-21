#!/bin/bash
# Fabrique tous les navires (version détaillée et version légère), plusieurs à la fois.
# Usage, depuis la racine du projet : bash scripts/blender/tout.sh [navire...]
BLENDER="${BLENDER:-/c/Program Files/Blender Foundation/Blender 5.2/blender.exe}"
cd "$(dirname "$0")/../.." || exit 1
export PYTHONDONTWRITEBYTECODE=1

fabriquer() {
    journal=$("$BLENDER" --background --factory-startup --python-exit-code 1 --python "scripts/blender/$1.py" -- $2 2>&1) \
        || { echo "ECHEC $1 $2"; echo "$journal" | grep -v HIP | tail -12; return 1; }
    echo "$journal" | grep '^OK'
}

for navire in "${@:-porte_avions cuirasse croiseur sous_marin torpilleur}"; do
    for n in $navire; do
        fabriquer "$n" "" &
        fabriquer "$n" --leger &
        [ "$(jobs -rp | wc -l)" -ge 4 ] && wait -n
    done
done
wait
