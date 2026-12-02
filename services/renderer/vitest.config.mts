import { defineConfig } from 'vitest/config';

export default defineConfig({
    test: {
        // Only the TypeScript sources: vitest 5 no longer skips the compiled (untracked) dist/ copies.
        dir: 'src',
        // src/config.ts exits without a token; tests mock fetch, so any value works and no .env is needed.
        env: { RENDERER_API_TOKEN: 'test-token' },
    },
});
