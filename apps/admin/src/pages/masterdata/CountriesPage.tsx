import type { ColumnDef } from "@tanstack/react-table";
import { StatusBadge } from "@skygo/ui";
import { z } from "zod";
import { CrudPage, type CrudConfig } from "@/components/CrudPage";
import type { Country } from "@/api/types";

const schema = z.object({
  iso2: z.string().length(2, "2-letter ISO code").toUpperCase(),
  iso3: z.string().length(3, "3-letter ISO code").toUpperCase(),
  name: z.string().min(1, "Name is required"),
  phone_code: z.string().max(8).nullable().optional(),
  status: z.enum(["active", "inactive"]),
});

const columns: ColumnDef<Country>[] = [
  { accessorKey: "iso2", header: "ISO-2" },
  { accessorKey: "iso3", header: "ISO-3" },
  { accessorKey: "name", header: "Name" },
  { accessorKey: "phone_code", header: "Dial code", cell: ({ row }) => row.original.phone_code ?? "—" },
  {
    accessorKey: "status",
    header: "Status",
    cell: ({ row }) => <StatusBadge status={row.original.status} />,
  },
];

const config: CrudConfig<Country> = {
  resource: "/admin/countries",
  columns,
  schema,
  empty: { iso2: "", iso3: "", name: "", phone_code: "", status: "active" },
  fields: [
    { name: "iso2", label: "ISO-2", type: "text", required: true, half: true, placeholder: "SS" },
    { name: "iso3", label: "ISO-3", type: "text", required: true, half: true, placeholder: "SSD" },
    { name: "name", label: "Name", type: "text", required: true, placeholder: "South Sudan" },
    { name: "phone_code", label: "Dial code", type: "text", half: true, placeholder: "+211" },
    {
      name: "status",
      label: "Status",
      type: "select",
      half: true,
      options: [
        { value: "active", label: "Active" },
        { value: "inactive", label: "Inactive" },
      ],
    },
  ],
};

export default function CountriesPage() {
  return <CrudPage title="Countries" config={config} />;
}
