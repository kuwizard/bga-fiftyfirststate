/*
 * A table downloads the cards of its own expansion only: BGA preloads all of
 * img/ unless the client tells it not to.
 */
import { expect, test, type NewTable } from './fixtures';

const EXPANSION_IMAGES = ['locationsera.jpg', 'locationswreckage.jpg'];
const CASES: [NonNullable<NewTable['variant']>, string[]][] = [
    ['base', []],
    ['new', ['locationsera.jpg']],
    ['wreckage', ['locationswreckage.jpg']],
];

for (const [variant, expected] of CASES) {
    test(`a "${variant}" table downloads no other expansion's images`, async ({ table, context }) => {
        const requested = new Set<string>();
        context.on('request', (request) => requested.add(new URL(request.url()).pathname.split('/').pop()!));

        const [a] = await table.create({ variant });
        const tab = await table.open(a);
        // The preload is over
        await expect.poll(() => tab.frame.evaluate(() => {
            const loaded = Object.values((window as any).gameui.bgaInternal.images.images_loading_status);
            return loaded.length > 0 && loaded.every((status) => status === true);
        })).toBe(true);

        expect(requested).toContain('locations.jpg');
        expect(EXPANSION_IMAGES.filter((image) => requested.has(image))).toEqual(expected);
    });
}
