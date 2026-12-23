import { defineConfig } from '@playwright/test';

// Os sites são criados por tools/navegador.mjs. Fora da CI usa o Edge instalado, sem baixar outro navegador.
export default defineConfig({
  testDir: 'tests/navegador',
  timeout: 60_000,
  fullyParallel: true,
  workers: 4,
  reporter: [['list']],
  outputDir: 'test-results',
  use: { channel: process.env.CI ? undefined : (process.env.AP_CANAL ?? 'msedge'), locale: 'pt-BR', trace: 'retain-on-failure' },
});
