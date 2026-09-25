import {defineConfig} from 'vitest/config';
import path from 'path';

// Kept separate from vite.config.js so the Laravel build plugin, which expects
// to be producing a manifest, is not loaded just to run tests. The `@` alias is
// declared here because that plugin is normally what supplies it.
export default defineConfig({
    resolve: {
        // npm scripts always run from the package root.
        alias: {'@': path.resolve(process.cwd(), 'resources/js')}
    },
    test: {
        include: ['resources/js/**/*.test.js'],
        // Most of what is worth testing is pure. Only the layers that touch
        // elements ask for a DOM, by being named *.dom.test.js.
        environment: 'node',
        environmentMatchGlobs: [['**/*.dom.test.js', 'jsdom']]
    }
});
