# =====================================================================
#  Bataille Navale : installation et lancement en un clic (Windows)
# ---------------------------------------------------------------------
#  Lancé par LANCER.bat (double-clic). Ce script :
#    1. vérifie que PHP 8.3, Composer et Node.js sont installés
#    2. récupère la dernière version du code (git pull)
#    3. crée le fichier .env (base SQLite, clés Reverb) la première fois
#    4. installe les dépendances (composer install, npm install)
#    5. crée la base de démonstration (migrate:fresh --seed)
#    6. compile le front (npm run build)
#    7. ouvre 3 fenêtres : serveur web, Reverb (temps réel), chronos
#    8. ouvre le navigateur sur http://localhost:8000
#
#  Options :
#    -Reinitialiser   recrée la base de démo (efface les parties jouées)
#    -SansMiseAJour   ne fait pas de git pull
# =====================================================================
param(
    [switch]$Reinitialiser,
    [switch]$SansMiseAJour
)

# 'Continue' : sous Windows PowerShell 5.1, 'Stop' transforme en erreur les simples messages
# que git ou composer écrivent sur la sortie d'erreur. On vérifie plutôt $LASTEXITCODE.
$ErrorActionPreference = 'Continue'
$racine = Split-Path -Parent $PSScriptRoot
Set-Location $racine

function Etape($texte)  { Write-Host ""; Write-Host "==> $texte" -ForegroundColor Cyan }
function Ok($texte)     { Write-Host "    OK  $texte" -ForegroundColor Green }
function Attention($t)  { Write-Host "    !!  $t" -ForegroundColor Yellow }
function Arret($texte) {
    Write-Host ""
    Write-Host "ERREUR : $texte" -ForegroundColor Red
    Write-Host ""
    exit 1
}

# Lance une commande externe et s'arrête si elle échoue
function Executer($description, [scriptblock]$commande) {
    Write-Host "    ... $description"
    & $commande
    if ($LASTEXITCODE -ne 0) { Arret "la commande « $description » a échoué (voir les messages au-dessus)." }
}

# Écrit un fichier texte en UTF-8 SANS BOM (sinon Laravel lit mal la 1re ligne du .env)
function EcrireTexte($chemin, $lignes) {
    $encodage = New-Object System.Text.UTF8Encoding($false)
    [System.IO.File]::WriteAllLines($chemin, [string[]]$lignes, $encodage)
}

function CleAleatoire($longueur) {
    $caracteres = 'abcdefghijklmnopqrstuvwxyz0123456789'.ToCharArray()
    -join (1..$longueur | ForEach-Object { $caracteres | Get-Random })
}

function PortOccupe($port) {
    try {
        $c = Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue
        return [bool]$c
    } catch { return $false }
}

Write-Host "=============================================" -ForegroundColor Cyan
Write-Host "   BATAILLE NAVALE - installation et lancement" -ForegroundColor Cyan
Write-Host "=============================================" -ForegroundColor Cyan

# ---------------------------------------------------------------------
Etape "1/8  Vérification des outils"
# ---------------------------------------------------------------------
foreach ($outil in 'php', 'composer', 'node', 'npm') {
    if (-not (Get-Command $outil -ErrorAction SilentlyContinue)) {
        Arret "« $outil » est introuvable. Installe Laragon (version Full, PHP 8.3) ou PHP 8.3 + Composer + Node.js LTS, puis relance. Avec Laragon : Menu > Outils > Path > « Ajouter Laragon au Path », ou lance LANCER.bat depuis le terminal de Laragon."
    }
}
$versionPhp = (& php -r 'echo PHP_VERSION;')
if ([version]($versionPhp -replace '[^0-9.].*$', '') -lt [version]'8.3') {
    Arret "PHP $versionPhp détecté : il faut PHP 8.3 ou plus (Laragon : Menu > PHP > Version)."
}
if ([version]($versionPhp -replace '[^0-9.].*$', '') -ge [version]'8.5') {
    Attention "PHP $versionPhp : Laravel 11 est prévu pour PHP 8.2 à 8.4. Ça devrait marcher, mais si tu vois des erreurs, choisis PHP 8.3 dans Laragon (Menu > PHP > Version)."
}
Ok "PHP $versionPhp"

$modules = (& php -m) -join ' '
foreach ($ext in 'pdo_sqlite', 'sqlite3', 'mbstring', 'openssl', 'fileinfo') {
    if ($modules -notmatch "\b$ext\b") {
        $ini = (& php -r 'echo php_ini_loaded_file();')
        Arret "l'extension PHP « $ext » n'est pas activée. Ouvre $ini, enlève le ; devant « extension=$ext », enregistre et relance."
    }
}
Ok "extensions PHP (sqlite, mbstring, openssl, fileinfo)"
Ok "Composer, Node $(& node -v), npm $(& npm -v)"

# ---------------------------------------------------------------------
Etape "2/8  Mise à jour du code"
# ---------------------------------------------------------------------
if ($SansMiseAJour) {
    Attention "mise à jour ignorée (-SansMiseAJour)"
} elseif ((Get-Command git -ErrorAction SilentlyContinue) -and (Test-Path (Join-Path $racine '.git'))) {
    $modifs = (& git status --porcelain --untracked-files=no)
    if ($modifs) {
        Attention "tu as des fichiers modifiés : pas de git pull (pour ne rien écraser)."
    } else {
        & git checkout main 2>$null | Out-Null
        & git pull --ff-only origin main
        if ($LASTEXITCODE -ne 0) { Attention "git pull a échoué : on continue avec le code actuel." } else { Ok "code à jour (branche main)" }
    }
} else {
    Attention "git introuvable : on continue avec le code actuel."
}

# ---------------------------------------------------------------------
Etape "3/8  Fichier .env"
# ---------------------------------------------------------------------
$fichierEnv = Join-Path $racine '.env'
$premiereInstallation = $false
if (-not (Test-Path $fichierEnv)) {
    $premiereInstallation = $true
    $lignes = Get-Content (Join-Path $racine '.env.example') -Encoding UTF8
    $lignes = $lignes | ForEach-Object {
        switch -Regex ($_) {
            '^APP_URL='            { 'APP_URL=http://localhost:8000'; break }
            # SQLite : pas de serveur MySQL à installer, la base est un simple fichier
            '^DB_CONNECTION='      { 'DB_CONNECTION=sqlite'; break }
            '^DB_(HOST|PORT|DATABASE|USERNAME|PASSWORD)=' { "# $_"; break }
            # Clés Reverb : n'importe quelle valeur, tant que serveur et navigateur ont la même
            '^REVERB_APP_ID='      { "REVERB_APP_ID=$(Get-Random -Minimum 100000 -Maximum 999999)"; break }
            '^REVERB_APP_KEY='     { "REVERB_APP_KEY=$(CleAleatoire 20)"; break }
            '^REVERB_APP_SECRET='  { "REVERB_APP_SECRET=$(CleAleatoire 20)"; break }
            default                { $_ }
        }
    }
    EcrireTexte $fichierEnv $lignes
    Ok ".env créé (SQLite + clés Reverb)"
} else {
    Ok ".env déjà présent (on le garde)"
}

$baseSqlite = Join-Path $racine 'database\database.sqlite'
$envTexte = Get-Content $fichierEnv -Raw
if ($envTexte -match '(?m)^DB_CONNECTION=sqlite' -and -not (Test-Path $baseSqlite)) {
    New-Item -ItemType File -Path $baseSqlite | Out-Null
    $premiereInstallation = $true
    Ok "base SQLite créée : database\database.sqlite"
}

# ---------------------------------------------------------------------
Etape "4/8  Dépendances PHP et JavaScript (long la première fois)"
# ---------------------------------------------------------------------
Executer "composer install" { composer install --no-interaction }
Executer "npm install"      { npm install --no-audit --no-fund }

if ((Get-Content $fichierEnv -Raw) -match '(?m)^APP_KEY=\s*$') {
    Executer "php artisan key:generate" { php artisan key:generate --force }
}

# ---------------------------------------------------------------------
Etape "5/8  Base de données de démonstration"
# ---------------------------------------------------------------------
if ($premiereInstallation -or $Reinitialiser) {
    Executer "php artisan migrate:fresh --seed" { php artisan migrate:fresh --seed --force }
    Ok "base de démo prête (comptes Amiral, Moussaillon... mot de passe : password)"
} else {
    Executer "php artisan migrate" { php artisan migrate --force }
    Ok "base existante conservée (relance avec -Reinitialiser pour repartir de zéro)"
}

# ---------------------------------------------------------------------
Etape "6/8  Compilation du front (Vite)"
# ---------------------------------------------------------------------
# Un ancien « npm run dev » laisse public\hot : le site chercherait alors Vite au lieu des fichiers compilés
$hot = Join-Path $racine 'public\hot'
if (Test-Path $hot) { Remove-Item $hot -Force }
Executer "npm run build" { npm run build }
Executer "php artisan optimize:clear" { php artisan optimize:clear }

# ---------------------------------------------------------------------
Etape "7/8  Démarrage des serveurs"
# ---------------------------------------------------------------------
$portReverb = 8080
if ($envTexte -match '(?m)^REVERB_PORT=(\d+)') { $portReverb = [int]$Matches[1] }
foreach ($p in 8000, $portReverb) {
    if (PortOccupe $p) { Attention "le port $p est déjà utilisé (une ancienne fenêtre est peut-être encore ouverte : ferme-la si le site ne marche pas)." }
}

function OuvrirFenetre($titre, $commande) {
    $script = "`$Host.UI.RawUI.WindowTitle = '$titre'; Set-Location '$racine'; Write-Host '$titre' -ForegroundColor Cyan; Write-Host '(ferme cette fenêtre pour arrêter)'; $commande"
    Start-Process powershell -ArgumentList '-NoExit', '-NoProfile', '-ExecutionPolicy', 'Bypass', '-Command', $script | Out-Null
    Ok $titre
}
OuvrirFenetre 'Bataille Navale - Site web (port 8000)' 'php artisan serve --port=8000'
OuvrirFenetre 'Bataille Navale - Reverb temps reel'    'php artisan reverb:start'
OuvrirFenetre 'Bataille Navale - Chronos (planificateur)' 'php artisan schedule:work'

# ---------------------------------------------------------------------
Etape "8/8  Ouverture du navigateur"
# ---------------------------------------------------------------------
$pret = $false
for ($i = 0; $i -lt 20 -and -not $pret; $i++) {
    Start-Sleep -Seconds 1
    $pret = PortOccupe 8000
}
Start-Process 'http://localhost:8000'

Write-Host ""
Write-Host "=============================================" -ForegroundColor Green
Write-Host "  C'est parti ! http://localhost:8000" -ForegroundColor Green
Write-Host "=============================================" -ForegroundColor Green
Write-Host "  Comptes de démo (mot de passe : password) :"
Write-Host "    Amiral       (niveau élevé, armes équipées)"
Write-Host "    Moussaillon  (pour jouer contre Amiral)"
Write-Host ""
Write-Host "  Tester le multijoueur : ouvre une fenêtre de navigation privée"
Write-Host "  (Ctrl+Maj+N), connecte-toi avec Moussaillon, crée un salon d'un"
Write-Host "  côté et rejoins-le avec le code de l'autre."
Write-Host ""
Write-Host "  Pour tout arrêter : ferme les 3 fenêtres « Bataille Navale »."
Write-Host ""
