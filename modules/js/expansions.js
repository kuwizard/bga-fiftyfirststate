export const NEW_ERA = 1012;
export const WRECKAGE = 1013;
const IMAGES = {
    [NEW_ERA]: ['locationsera.jpg'],
    [WRECKAGE]: ['locationswreckage.jpg'],
};
export function skipOtherExpansionsImages(bga, played) {
    const others = Object.keys(IMAGES).map(Number).filter((expansion) => expansion !== played);
    bga.images.dontPreloadImages(others.flatMap((expansion) => IMAGES[expansion]));
}
