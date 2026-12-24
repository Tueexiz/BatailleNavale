{{-- Page publique : la première vue de ceux qui n'ont pas de compte, et la seule que Google peut lire --}}
<!DOCTYPE html>
<html lang="fr">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <x-seo titre="Bataille Navale en ligne gratuite, en 3D et à plusieurs"
            description="Joue à la bataille navale en ligne dans ton navigateur : contre l'IA, en duel ou en équipe jusqu'à 16 contre 16. Gratuit, en 3D, sans téléchargement." />
        <x-icones-site />

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=archivo:400,500,600,700|archivo-black:400&display=swap" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-encre antialiased">
        <main>
            <header class="accueil">
                <x-fond-mer :mot="['BATAILLE', 'NAVALE']" />
                <div class="voile-bas"></div>

                <nav class="entree absolute top-5 left-5 right-5 lg:top-9 lg:left-11 lg:right-11 flex justify-between gap-5" aria-label="Pages">
                    <span class="flex gap-5 lg:gap-7">
                        <a href="#regles" class="lien">Règles</a>
                        <a href="#questions" class="lien">Questions</a>
                    </span>
                    <a href="{{ route('login') }}" class="lien">Se connecter</a>
                </nav>

                <div class="absolute inset-x-5 bottom-8 lg:inset-x-11 lg:bottom-9 flex items-end justify-between gap-6">
                    <div class="entree max-w-2xl" style="--i: 1">
                        <h1 class="presentation-titre">Bataille navale en ligne</h1>
                        <p class="mt-3 text-lg text-pretty">Contre l'IA, en duel ou en équipe, jusqu'à 16 contre 16. Gratuit, dans ton navigateur.</p>
                    </div>
                    <a href="{{ route('register') }}" class="jouer entree flex items-center justify-center" style="--i: 2">Jouer</a>
                </div>
            </header>

            <div class="relative bg-bleu">
                <div class="presentation">
                    <section aria-labelledby="modes">
                        <h2 id="modes">Trois façons de jouer</h2>
                        <dl>
                            <div><dt>Contre l'IA</dt><dd>La partie démarre tout de suite, sans chrono. Parfait pour apprendre.</dd></div>
                            <div><dt>Duel en ligne</dt><dd>Un contre un face à un vrai joueur, avec {{ config('jeu.chrono.duree_tour') }} secondes par tir.</dd></div>
                            <div><dt>En équipe</dt><dd>De 2 contre 2 à 16 contre 16, sur une grande grille partagée qui va jusqu'à 40 cases de côté.</dd></div>
                        </dl>
                    </section>

                    <section id="regles" aria-labelledby="titre-regles">
                        <h2 id="titre-regles">Les règles de la bataille navale</h2>
                        <div>
                            <p>Coule les 5 navires ennemis avant de perdre les tiens. En un contre un, la grille fait 10 cases sur 10.</p>
                            <ol>
                                <li><strong>Place ta flotte.</strong> Un porte-avions de 5 cases, un cuirassé de 4, un croiseur et un sous-marin de 3, un torpilleur de 2. Ils ne peuvent pas se chevaucher.</li>
                                <li><strong>Tire chez l'ennemi.</strong> Une case par tour. Raté, il n'y avait que de l'eau. Touché, le navire brûle.</li>
                                <li><strong>Coule toute sa flotte.</strong> Un navire coule quand toutes ses cases sont touchées. Le premier qui coule les 5 gagne.</li>
                            </ol>
                        </div>
                    </section>

                    <section aria-labelledby="plus">
                        <h2 id="plus">Ce qui change du papier</h2>
                        <dl>
                            <div><dt>Armes spéciales</dt><dd>Une arme par navire. Elle se charge quand tu tires, et se perd si le navire coule.</dd></div>
                            <div><dt>Séries de tirs</dt><dd>Enchaîne les tirs réussis pour révéler une zone, brouiller le radar ou tirer trois fois de suite.</dd></div>
                            <div><dt>Caisses bonus</dt><dd>Cache-les sur la grille adverse, puis tire dessus pour gagner des pièces et de l'expérience.</dd></div>
                            <div><dt>Boutique</dt><dd>Débloque des armes et des bateaux avec les pièces gagnées en jouant.</dd></div>
                        </dl>
                    </section>

                    <section id="questions" aria-labelledby="titre-questions">
                        <h2 id="titre-questions">Questions fréquentes</h2>
                        <dl>
                            <div><dt>Le jeu est-il gratuit ?</dt><dd>Oui. Les pièces de la boutique se gagnent en jouant, elles ne s'achètent pas.</dd></div>
                            <div><dt>Faut-il installer quelque chose ?</dt><dd>Non, le jeu s'ouvre dans le navigateur. Il faut seulement créer un compte.</dd></div>
                            <div><dt>Comment jouer avec un ami ?</dt><dd>Crée un salon et donne-lui le code. La partie commence quand tout le monde est prêt.</dd></div>
                            <div><dt>Peut-on jouer seul ?</dt><dd>Oui, contre l'IA, sans limite de temps.</dd></div>
                        </dl>
                    </section>

                    <p class="flex flex-wrap items-center gap-4">
                        <a href="{{ route('register') }}" class="bouton-vif">Créer un compte</a>
                        <a href="{{ route('login') }}" class="lien">J'ai déjà un compte</a>
                    </p>
                    <footer class="text-sm">Un jeu créé par <a href="https://rdemesmay.fr/" class="underline underline-offset-4">Robin Demesmay</a></footer>
                </div>
            </div>
        </main>
    </body>
</html>
