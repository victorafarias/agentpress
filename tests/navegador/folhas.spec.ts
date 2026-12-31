// Quem ganha entre as duas folhas do site e o CSS de um componente. É o que a seção "CSS do site inteiro" do guia theme promete, na conta do próprio navegador.
import { expect, test, type Page } from '@playwright/test';
import { SERRA } from './comum';

const larguras = (page: Page) => page.locator('.jrn-fone').evaluateAll((l) => l.map((e) => getComputedStyle(e).width));

test('a folha de ajustes ganha de uma variação escrita na de base, e o componente também', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  // Em tela cheia valem as três: a base pesa o que foi escrito, e as outras duas, uma classe a mais.
  await page.goto(`${SERRA}/folhas-em-tela-cheia/`);
  expect(await larguras(page), 'só duas classes a mais fazem a base ganhar').toEqual(['300px', '300px', '200px']);
  // Fora dela a regra dos ajustes não alcança ninguém, e sobram a base e o plugin.
  await page.goto(`${SERRA}/folhas/`);
  expect(await larguras(page)).toEqual(['250px', '250px', '200px']);
});

test('o texto entre aspas chega inteiro', async ({ page }) => {
  await page.goto(`${SERRA}/folhas/`);
  expect(await page.locator('.jrn-fone').first().evaluate((e) => getComputedStyle(e, '::before').content)).toBe('", "');
});
