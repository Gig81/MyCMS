import js from '@eslint/js';
import prettier from 'eslint-config-prettier';
import reactHooks from 'eslint-plugin-react-hooks';
import reactRefresh from 'eslint-plugin-react-refresh';
import globals from 'globals';
import tseslint from 'typescript-eslint';

export default tseslint.config(
  { ignores: ['node_modules', 'coverage', 'eslint.config.js', 'src/shared/api-types.ts'] },
  {
    files: ['**/*.{ts,tsx}'],
    extends: [js.configs.recommended, ...tseslint.configs.strictTypeChecked],
    languageOptions: {
      globals: globals.browser,
      parserOptions: {
        projectService: true,
        tsconfigRootDir: import.meta.dirname,
      },
    },
    plugins: {
      'react-hooks': reactHooks,
      'react-refresh': reactRefresh,
    },
    rules: {
      ...reactHooks.configs.recommended.rules,
      'react-refresh/only-export-components': ['warn', { allowConstantExport: true }],
    },
  },
  // Punto d'ingresso: monta l'app e non esporta componenti.
  { files: ['src/main.tsx'], rules: { 'react-refresh/only-export-components': 'off' } },
  // Moduli dell'admin che esportano componenti insieme a funzioni e hook di supporto.
  {
    files: ['src/admin/ui.tsx', 'src/admin/components/*.tsx', 'src/admin/unsaved.tsx'],
    rules: { 'react-refresh/only-export-components': 'off' },
  },
  prettier,
);
