import { createConfig } from "@skygo/config/eslint/base.js";

export default [
  ...createConfig({ tsconfigRootDir: import.meta.dirname }),
  // openapi-typescript output — style rules don't apply to generated code
  { ignores: ["src/generated/**"] },
];
