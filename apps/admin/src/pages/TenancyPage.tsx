import { useMemo } from "react";
import type { ColumnDef } from "@tanstack/react-table";
import { StatusBadge } from "@skygo/ui";
import { z } from "zod";
import { useResourceList } from "@/api/hooks";
import type { Branch, Company } from "@/api/types";
import { CrudPage, type CrudConfig } from "@/components/CrudPage";

const companyConfig: CrudConfig<Company> = {
  resource: "/companies",
  columns: [
    { accessorKey: "code", header: "Code" },
    { accessorKey: "name", header: "Name" },
    {
      accessorKey: "branches_count",
      header: "Branches",
      cell: ({ row }) => row.original.branches_count ?? "—",
    },
    {
      accessorKey: "status",
      header: "Status",
      cell: ({ row }) => <StatusBadge status={row.original.status} />,
    },
  ],
  empty: { code: "", name: "", status: "active" },
  schema: z.object({
    code: z.string().min(1, "Required").max(20),
    name: z.string().min(1, "Required").max(255),
    status: z.enum(["active", "suspended"]),
  }),
  toForm: (c) => ({ code: c.code, name: c.name, status: c.status }),
  searchPlaceholder: "Code or name…",
  fields: [
    { name: "code", label: "Code", type: "text", required: true, half: true, placeholder: "SKY" },
    {
      name: "status", label: "Status", type: "select", required: true, half: true,
      options: [
        { value: "active", label: "Active" },
        { value: "suspended", label: "Suspended" },
      ],
    },
    { name: "name", label: "Name", type: "text", required: true, placeholder: "SkyGo Airways" },
  ],
};

const branchSchema = z.object({
  company: z
    .object({ id: z.number(), label: z.string() })
    .nullable()
    .refine((v) => v !== null, "Pick a company"),
  code: z.string().min(1, "Required").max(20),
  name: z.string().min(1, "Required").max(255),
  type: z.enum(["hq", "office", "airport_counter"]),
  status: z.enum(["active", "suspended"]),
});

export default function TenancyPage() {
  // Same "/companies" resource key the CrudPage mutations invalidate — the
  // name map and the branch company picker stay fresh after edits.
  const companies = useResourceList<Company>("/companies", { per_page: 100 });
  const companyName = useMemo(() => {
    const map = new Map((companies.data?.data ?? []).map((c) => [c.id, `${c.code} — ${c.name}`]));
    return (id: number) => map.get(id) ?? `#${String(id)}`;
  }, [companies.data]);

  const branchColumns = useMemo<ColumnDef<Branch>[]>(
    () => [
      { accessorKey: "code", header: "Code" },
      { accessorKey: "name", header: "Name" },
      {
        accessorKey: "company_id",
        header: "Company",
        cell: ({ row }) => companyName(row.original.company_id),
      },
      {
        accessorKey: "type",
        header: "Type",
        cell: ({ row }) => <StatusBadge status={row.original.type} />,
      },
      {
        accessorKey: "status",
        header: "Status",
        cell: ({ row }) => <StatusBadge status={row.original.status} />,
      },
    ],
    [companyName],
  );

  const branchConfig = useMemo<CrudConfig<Branch>>(
    () => ({
      resource: "/branches",
      columns: branchColumns,
      empty: { code: "", name: "", type: "office", status: "active", company: null },
      schema: branchSchema,
      toForm: (b) => ({
        code: b.code,
        name: b.name,
        type: b.type,
        status: b.status,
        company: { id: b.company_id, label: companyName(b.company_id) },
      }),
      searchPlaceholder: "Code or name…",
      fields: [
        {
          name: "company", label: "Company", type: "search", required: true,
          endpoint: "/companies",
          getLabel: (c: Company) => `${c.code} — ${c.name}`,
        },
        { name: "code", label: "Code", type: "text", required: true, half: true, placeholder: "JUB-AP" },
        {
          name: "type", label: "Type", type: "select", required: true, half: true,
          options: [
            { value: "hq", label: "Headquarters" },
            { value: "office", label: "Office" },
            { value: "airport_counter", label: "Airport counter" },
          ],
        },
        { name: "name", label: "Name", type: "text", required: true, placeholder: "Juba Airport Counter" },
        {
          name: "status", label: "Status", type: "select", required: true, half: true,
          options: [
            { value: "active", label: "Active" },
            { value: "suspended", label: "Suspended" },
          ],
        },
      ],
    }),
    [branchColumns, companyName],
  );

  return (
    <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
      <CrudPage title="Companies" config={companyConfig} />
      <CrudPage title="Branches" config={branchConfig} />
    </div>
  );
}
