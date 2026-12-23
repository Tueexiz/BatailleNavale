/* Refait les affiches d'attente (public/images/affiches) : la première image de chaque cinématique, sous chaque ciel.
   Toutes sont prises sur la page de placement, sans navire posé : au combat, chaque joueur a sa propre flotte.
   À lancer avec Playwright, une page de placement ouverte (/parties/…/placement). Chaque image est ensuite convertie en WebP :
   ffmpeg -i cale-jour.png -vf scale=2100:-1 -quality 78 public/images/affiches/cale-jour.webp */
async (page) => {
    const DOSSIER = 'storage/app/affiches/';
    await page.setViewportSize({ width: 2520, height: 1080 }); // très large : l'affiche couvre tous les écrans
    const placement = page.url().split('?')[0];
    const faites = [];
    for (const film of ['cale', 'combat']) {
        for (const meteo of ['jour', 'couchant', 'tempete']) {
            await page.goto(`${placement}?cinematique=${film}&meteo=${meteo}`);
            await page.addStyleTag({ content: '.ouverture { visibility: hidden !important }' });
            await page.waitForFunction(() => document.querySelector('.ouverture-film'), null, { timeout: 20000 });
            await page.screenshot({ path: `${DOSSIER}${film}-${meteo}.png` });
            faites.push(`${film}-${meteo}`);
        }
    }
    await page.setViewportSize({ width: 1440, height: 810 });
    return faites;
}
