import { execSync } from "node:child_process";
import path from "node:path";
import type { FullConfig } from "@playwright/test";

/**
 * Dev fixtures accumulate sold/held seats on the flights the specs book.
 * Top up `authorized` on all future flights once per run so availability
 * never drains mid-suite.
 */
export default function globalSetup(_config: FullConfig) {
  const apiDir = path.resolve(__dirname, "..", "..", "api");
  execSync(
    `php artisan tinker --execute="include 'e2e_inventory_setup.php';"`,
    { cwd: apiDir, stdio: "pipe" },
  );
}
