import type { ColumnDef } from "@tanstack/react-table";
import { DataTable, PageHeader, StatusBadge } from "@skygo/ui";
import { useBranches, useCompanies } from "@/api/hooks";
import type { Branch, Company, Paginated } from "@/api/types";
import { Card } from "@/components/ui";

function rows<T>(data: Paginated<T> | T[] | undefined): T[] {
  if (!data) return [];
  return Array.isArray(data) ? data : data.data;
}

const companyColumns: ColumnDef<Company>[] = [
  { accessorKey: "code", header: "Code" },
  { accessorKey: "name", header: "Name" },
  {
    accessorKey: "status",
    header: "Status",
    cell: ({ row }) => <StatusBadge status={row.original.status} />,
  },
];

const branchColumns: ColumnDef<Branch>[] = [
  { accessorKey: "code", header: "Code" },
  { accessorKey: "name", header: "Name" },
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
];

export default function TenancyPage() {
  const companies = useCompanies();
  const branches = useBranches();
  const companyList = rows(companies.data);

  return (
    <div>
      <PageHeader title="Companies & Branches" breadcrumbs={[{ label: "Administration" }, { label: "Tenancy" }]} />

      <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <Card title={`Companies (${String(companyList.length)})`}>
          <DataTable columns={companyColumns} data={companyList} loading={companies.isPending} emptyTitle="No companies" />
        </Card>
        <Card title={`Branches (${String(rows(branches.data).length)})`}>
          <DataTable
            columns={branchColumns}
            data={rows(branches.data)}
            loading={branches.isPending}
            emptyTitle="No branches"
            emptyDescription="Branches appear once a company registers counters or desks."
          />
        </Card>
      </div>
    </div>
  );
}
