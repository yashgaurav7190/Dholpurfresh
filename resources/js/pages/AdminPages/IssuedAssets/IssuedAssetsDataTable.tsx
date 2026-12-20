import { useEffect, useState, useCallback } from "react";
import api from "@/lib/api";
import { recordStatusColumn, useRecordActions } from "@/skote/recordActions";
import ReportTable from "@/skote/ReportTable";
import { useNavigate } from "react-router";
import { HistoryModal } from "./HistoryModal";
import {
  formatDate,
  getColumnDisplayName,
  mergeSpecialColumns,
} from "./utils";

interface AssetReport {
  [key: string]: unknown;
}

export default function IssuedAssetsDataTable() {
  const [reports, setReports] = useState<AssetReport[]>([]);
  const [columns, setColumns] = useState<string[]>([]);
  const [loading, setLoading] = useState(false);
  const [page, setPage] = useState(1);
  const [limit, setLimit] = useState(10);
  const [total, setTotal] = useState(0);
  const [selectedHistory, setSelectedHistory] = useState<
    Record<string, unknown>[] | null
  >(null);
  const [filter, setFilter] = useState("");

  const navigate = useNavigate();
  const ownerOf = (r: AssetReport) => r.subAdminId as { _id?: number; name?: string } | number | null;
  const records = useRecordActions<AssetReport>({
    type: "issued-assets",
    label: (r) => {
      const owner = ownerOf(r);
      return `assets issued to ${(typeof owner === "object" && owner?.name) || "this Sub Admin"}`;
    },
    disableHint: "The Sub Admin can't hand out more of these assets until it is enabled again.",
    onToggleDeleted: () => setPage(1),
  });
  const { showDeleted, version } = records;
  const edit = (r: AssetReport) => {
    const owner = ownerOf(r);
    navigate("/admin/issue-assets-to-sub-admin", { state: { subAdminId: typeof owner === "object" ? owner?._id : owner } });
  };

  const fetchReports = useCallback(
    async (pageNumber: number) => {
      try {
        setLoading(true);
        const res = await api.get(
          `/api/admin/get-all-issued-assets-report`,
          {
            params: { page: pageNumber, limit, ...(showDeleted ? { deleted: 1 } : {}) },
            
          }
        );

        const data = res.data.data || [];

        setReports(data);
        setColumns(
          data.length > 0
            ? mergeSpecialColumns(
                Array.from(
                  new Set(
                    data.flatMap((row: Record<string, unknown>) =>
                      Object.keys(row)
                    )
                  )
                )
              )
            : ["dpsCount", "bondCount", "remark"]
        );
        setTotal(res.data.totalReports ?? 0);
        setPage(res.data.currentPage || 1);
      } catch (err) {
        // The API answers 404 when there is nothing to list.
        setReports([]);
        setTotal(0);
        if ((err as { response?: { status?: number } }).response?.status !== 404) console.error("Error fetching issued assets reports:", err);
      } finally {
        setLoading(false);
      }
    },
    [limit, showDeleted]
  );

  useEffect(() => {
    fetchReports(page);
  }, [page, fetchReports, version]);

  const filteredReports = !filter
    ? reports
    : reports.filter((row) =>
        columns.some((col) => {
          let val = row[col];

          if ((col === "dpsCount" || col === "bondCount") && val === undefined) {
            val = "";
          }

          let str = "";

          if (col === "uploadedOn") {
            str = formatDate(val as string | Date | null, true);
          } else if (col === "docDate") {
            str = formatDate(val as string | Date | null);
          } else if (Array.isArray(val) && col === "history") {
            str = `history: ${val.length}`;
          } else if (typeof val === "object" && val !== null) {
            str = Object.values(val as Record<string, unknown>).join(", ");
          } else {
            str = String(val ?? "");
          }

          return str.toLowerCase().includes(filter.trim().toLowerCase());
        })
      );

  const renderCellContent = (
    col: string,
    rowData: Record<string, unknown>
  ): React.ReactNode => {
    const val = rowData[col];

    if (col === "dpsCount" || col === "bondCount") {
      return (val ?? "") as React.ReactNode;
    }

    if (col === "uploadedOn") {
      return formatDate(val as string | Date | null, true);
    }

    if (col === "docDate") {
      return formatDate(val as string | Date | null);
    }

    if (Array.isArray(val) && col === "history") {
      return (
        <button
          type="button"
          className="btn btn-sm btn-soft-primary text-nowrap"
          onClick={() => setSelectedHistory(val as Record<string, unknown>[])}
        >
          <i className="bx bx-history me-1" />
          History ({val.length})
        </button>
      );
    }

    if (
      col === "subAdminId" &&
      typeof val === "object" &&
      val !== null
    ) {
      return (
        <div>
          {Object.entries(val as Record<string, unknown>).map(
            ([k, v], idx) => (
              <div key={idx}>
                {`${k}: ${v}`}
                {idx !==
                  Object.entries(val as Record<string, unknown>).length -
                    1 && ","}
              </div>
            )
          )}
        </div>
      );
    }

    if (typeof val === "object" && val !== null) {
      return Object.values(val as Record<string, unknown>).join(", ");
    }

    return (val ?? "") as React.ReactNode;
  };

  return (
    <>
      <ReportTable<AssetReport>
        id="admin-issued-assets"
        columns={columns}
        rows={filteredReports}
        loading={loading}
        page={page}
        pageSize={limit}
        total={total}
        onPageChange={setPage}
        onPageSizeChange={(size) => {
          setLimit(size);
          setPage(1);
        }}
        search={filter}
        onSearchChange={setFilter}
        headerLabel={getColumnDisplayName}
        emptyMessage={showDeleted ? "No deleted records." : "No assets have been issued yet."}
        toolbar={records.toggle}
        extraColumns={[
          recordStatusColumn<AssetReport>(),
          { key: "__actions", header: "Action", sortable: false, searchable: false, render: (row) => records.buttons(row, { onEdit: () => edit(row) }) },
        ]}
        renderCell={(col, row) => renderCellContent(col, row as Record<string, unknown>)}
      />

      {records.element}

      {/* History Modal */}
      <HistoryModal
        isOpen={!!selectedHistory}
        onClose={() => setSelectedHistory(null)}
        history={selectedHistory}
      />
    </>
  );
}
