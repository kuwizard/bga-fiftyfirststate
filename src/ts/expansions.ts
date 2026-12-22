/** The values of the "Expansions" table option */
export const NEW_ERA = 1012;
export const WRECKAGE = 1013;

/** What only a table with the expansion shows, in img/ */
const IMAGES: { [expansion: number]: string[] } = {
    [NEW_ERA]: ['locationsera.jpg'],
    [WRECKAGE]: ['locationswreckage.jpg'],
};

/** BGA preloads every image of img/ once setup() is over, unless told not to */
export function skipOtherExpansionsImages(bga: FsBga, played: number): void {
    const others = Object.keys(IMAGES).map(Number).filter((expansion) => expansion !== played);
    bga.images.dontPreloadImages(others.flatMap((expansion) => IMAGES[expansion]));
}
