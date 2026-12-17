/** @type {import('eslint').Linter.Config} */
module.exports = {
  root: true,
  env: {
    jquery: true,
    es6: true,
  },
  overrides: [
    {
      files: ['./**/index.ts'],
      plugins: ['sort-exports'],
      rules: {
        'sort-exports/sort-exports': ['warn', {sortDir: 'asc', sortExportKindFirst: 'type'}],
      },
    },
    {
      files: ['./**/*.vue'],
      extends: ['@myparcel-dev/eslint-config-prettier-typescript-vue', '@myparcel-dev/eslint-config-import'],
      rules: {
        '@typescript-eslint/no-misused-promises': 'off',
        'import/first': 'off',
        'vue/no-empty-component-block': 'off',
        'vue/no-undef-components': [
          'error',
          {
            ignorePatterns: ['^Pdk(?:\\w)+$'],
          },
        ],
      },
    },
    {
      files: ['./**/*.ts', './**/*.tsx'],
      // Must be the same as for .vue files. Otherwise ESLint cannot parse .ts and .vue files in one run.
      parserOptions: {
        extraFileExtensions: ['.vue'],
      },
      extends: ['@myparcel-dev/eslint-config-prettier-typescript', '@myparcel-dev/eslint-config-import'],
      rules: {
        'class-methods-use-this': 'off',
        '@typescript-eslint/explicit-function-return-type': 'off',
        '@typescript-eslint/no-misused-promises': 'off',
      },
    },
    {
      files: ['*.js', '*.cjs', '*.mjs'],
      parserOptions: {
        sourceType: 'module',
      },
      extends: [
        '@myparcel-dev/eslint-config-node',
        '@myparcel-dev/eslint-config-esnext',
        '@myparcel-dev/eslint-config-prettier',
      ],
    },
    {
      files: ['./**/*.spec.*', './**/*.test.*', './**/__tests__/**'],
      rules: {
        '@typescript-eslint/no-magic-numbers': 'off',
        'max-len': 'off',
        'max-lines-per-function': 'off',
      },
    },
  ],
};
