// Draws the words of tests/Fixtures/bangla/words.json with Chromium. The PDF test compares mPDF's drawing with these.
// Run it only when the font or the words change, and look at the result: node tools/bangla-pictures.mjs
import { readFileSync } from 'node:fs';
import { chromium } from 'playwright';

const folder = 'tests/Fixtures/bangla';
const { conjuncts, sentences } = JSON.parse(readFileSync(`${folder}/words.json`, 'utf8'));
const font = (name) => readFileSync(`resources/fonts/HindSiliguri-${name}.ttf`).toString('base64');
const browser = await chromium.launch();
// 150 dots per inch, like the picture of the PDF: 96 CSS pixels are one inch.
const page = await browser.newPage({ deviceScaleFactor: 150 / 96, viewport: { width: 794, height: 1123 } });
for (const [weight, name] of [
    [400, 'Regular'],
    [700, 'Bold'],
]) {
    for (const [kind, words, columns] of [
        ['conjuncts', conjuncts, 4],
        ['sentences', sentences, 1],
    ]) {
        const cells = words
            .map((word, n) => {
                const [left, top] = [15 + (n % columns) * (180 / columns), 12 + Math.floor(n / columns) * (columns === 1 ? 9 : 12)];
                return `<div style="position:absolute;left:${left}mm;top:${top}mm;font:${weight} 14pt/1.5 T;white-space:nowrap">${word}</div>`;
            })
            .join('');
        await page.setContent(
            `<style>@font-face{font-family:T;font-weight:${weight};src:url(data:font/ttf;base64,${font(name)})}body{margin:0;background:#fff;color:#000}</style>${cells}`,
        );
        await page.evaluate(() => document.fonts.ready);
        await page.screenshot({ path: `${folder}/${kind}-${weight}.png`, clip: { x: 0, y: 0, width: 794, height: 1123 } });
    }
}
await browser.close();
