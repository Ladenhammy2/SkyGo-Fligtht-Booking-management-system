import type { ColumnDef } from "@tanstack/react-table";
import { StatusBadge } from "@skygo/ui";
import { z } from "zod";
import { CrudPage, type CrudConfig } from "@/components/CrudPage";
import type { Airline } from "@/api/types";

const mediaPick = z.object({ id: z.number(), url: z.string() }).nullable();

const schema = z.object({
  iata_code: z.string().length(2, "2-letter IATA").toUpperCase(),
  icao_code: z.union([z.literal(""), z.string().length(3).toUpperCase()]).optional(),
  name: z.string().min(1, "Name is required"),
  logo: mediaPick.optional(),
  status: z.enum(["active", "inactive"]),
});

const columns: ColumnDef<Airline>[] = [
  {
    id: "logo",
    header: "",
    enableSorting: false,
    cell: ({ row }) =>
      row.original.logo ? (
        <img src={row.original.logo.urls.sm} alt={row.original.name} className="h-8 w-8 rounded object-contain" />
      ) : null,
  },
  { accessorKey: "iata_code", header: "IATA" },
  { accessorKey: "icao_code", header: "ICAO", cell: ({ row }) => row.original.icao_code ?? "—" },
  { accessorKey: "name", header: "Airline" },
  {
    accessorKey: "status",
    header: "Status",
    cell: ({ row }) => <StatusBadge status={row.original.status} />,
  },
];

const config: CrudConfig<Airline> = {
  resource: "/admin/airlines",
  columns,
  schema,
  empty: { iata_code: "", icao_code: "", name: "", logo: null, status: "active" },
  fields: [
    { name: "iata_code", label: "IATA code", type: "text", required: true, half: true, placeholder: "ET" },
    { name: "icao_code", label: "ICAO code", type: "text", half: true, placeholder: "ETH" },
    { name: "name", label: "Airline name", type: "text", required: true, placeholder: "Ethiopian Airlines" },
    { name: "logo", label: "Logo", type: "media" },
    {
      name: "status",
      label: "Status",
      type: "select",
      options: [
        { value: "active", label: "Active" },
        { value: "inactive", label: "Inactive" },
      ],
    },
  ],
  toForm: (a) => ({
    iata_code: a.iata_code,
    icao_code: a.icao_code ?? "",
    name: a.name,
    logo: a.logo ? { id: a.logo.id, url: a.logo.urls.sm } : null,
    status: a.status,
  }),
  toPayload: (v) => ({
    iata_code: v.iata_code,
    icao_code: v.icao_code ?? null,
    name: v.name,
    logo_media_id: (v.logo as { id: number } | null)?.id ?? null,
    status: v.status,
  }),
};

export default function AirlinesPage() {
  return <CrudPage title="Airlines" config={config} />;
}
