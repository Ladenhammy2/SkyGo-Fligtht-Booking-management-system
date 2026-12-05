import js from "@eslint/js";
import prettier from "eslint-config-prettier";
import tseslint from "typescript-eslint";

/**
 * Shared flat ESLint config for all SkyGo TS/React packages.
 * Consumers: `export default createConfig({ tsconfigRootDir: import.meta.dirname })`.
 */
export function createConfig({ tsconfigRootDir }) {
  return tseslint.config(
    {
      ignores: ["**/dist/**", "**/.next/**", "**/build/**", "**/coverage/**"],
    },
    js.configs.recommended,
    {
      files: ["**/*.{ts,tsx,mts,cts}"],
      extends: [
        ...tseslint.configs.strictTypeChecked,
        ...tseslint.configs.stylisticTypeChecked,
      ],
      languageOptions: {
        parserOptions: { projectService: true, tsconfigRootDir },
      },
      rules: {
        "@typescript-eslint/consistent-type-imports": "error",
        "@typescript-eslint/no-unused-vars": [
          "error",
          { argsIgnorePattern: "^_", varsIgnorePattern: "^_" },
        ],
        "@typescript-eslint/no-misused-promises": [
          "error",
          { checksVoidReturn: { attributes: false } },
        ],
      },
    },
    prettier,
  );
}

export default createConfig;
