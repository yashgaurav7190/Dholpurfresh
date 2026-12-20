import { DatePicker, FormField, MaxLengthInput, TouchSpin } from "@/skote/form";

import { useEffect, useState } from "react";
import api from "@/lib/api";
import { recordStatusColumn, useRecordActions } from "@/skote/recordActions";
import ReportTable from "@/skote/ReportTable";
import RecordsTable from "@/skote/RecordsTable";
import { Modal } from "../../../components/ui/modal";
import { useSidebar } from "../../../context/SidebarContext";

// Add prop types
interface UploadedSalesDataTableProps {
  startDate?: string | null;
  endDate?: string | null;
}

interface History {
  [key: string]: any;
}

interface SalesReport {
  history?: History[];
  edited?: boolean;
  [key: string]: any;
}

function isDateLike(value: any) {
  if (!value) return false;

  // Only YYYY-MM-DD… strings: Chrome also parses names such as "Item 1" as dates.
  if (typeof value === "number") return false;
  if (typeof value === "string" && !/^\d{4}-\d{2}-\d{2}/.test(value)) return false;

  const date = new Date(value);
  return !isNaN(date.getTime());
}

function formatAnyDate(value: any, withTime = false) {
  if (!isDateLike(value)) return value;

  const date = new Date(value);
  return new Intl.DateTimeFormat("en-GB", {
    day: "2-digit",
    month: "short",
    year: "numeric",
    ...(withTime && { hour: "2-digit", minute: "2-digit" }),
  }).format(date);
}

// Make it accept startDate and endDate as props
// Shown while there are no records (columns otherwise come from the data).
const DEFAULT_COLUMNS = ["docDate", "vlcUploaderCode", "itemCode", "itemName", "quantity", "uploadedOn"];

export default function UploadedSalesDataTable({ startDate, endDate }: UploadedSalesDataTableProps) {

  const [reports, setReports] = useState<SalesReport[]>([]);
  const [columns, setColumns] = useState<string[]>([]);
  const [loading, setLoading] = useState(false);

  const [page, setPage] = useState(1);
  const [limit, setLimit] = useState(10);
  const [total, setTotal] = useState(0);

  const [isEditModalOpen, setIsEditModalOpen] = useState(false);
  const [editData, setEditData] = useState<SalesReport | null>(null);

  const [selectedHistory, setSelectedHistory] = useState<History[] | null>(null);

  // Use searchText/setSearchText from SidebarContext
  const { searchText, setSearchText } = useSidebar();
  const records = useRecordActions<SalesReport>({
    type: "sales-reports",
    label: (r) => `sales report of ${r.vlcUploaderCode}, ${r.itemName ?? r.itemCode ?? ""}`,
    disableHint: "Supervisors and vendors no longer see it. It can be enabled again at any time.",
    onToggleDeleted: () => setPage(1),
  });

  const hiddenColumns = [
    "_id",
    "__v",
    "createdAt",
    "updatedAt",
    "uploadedBy",
    "history",
  ];

  // Include startDate and endDate in API params
  const fetchReports = async (pageNumber: number, search: string) => {
    try {
      setLoading(true);

      const params: any = { page: pageNumber, limit, search: search.trim(), ...records.params };
      if (startDate) params.startDate = startDate;
      if (endDate) params.endDate = endDate;

      const res = await api.get(
        `/api/sub-admin/get-uploaded-sales-report`,
        {
          params,
          
        }
      );

      const list = res.data.data || [];

      setReports(list);
      setColumns(
        list.length > 0
          ? Object.keys(list[0]).filter((col) => !hiddenColumns.includes(col))
          : []
      );

      setTotal(res.data.totalReports ?? 0);
      setPage(res.data.currentPage || 1);
    } catch (error) {
      console.error("Error fetching sales reports:", error);
    } finally {
      setLoading(false);
    }
  };

  // Fetch reports on page, searchText, startDate, endDate change
  useEffect(() => {
    fetchReports(page, searchText || "");
    // eslint-disable-next-line
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [page, limit, searchText, startDate, endDate, records.version, records.showDeleted]);

  const openEditModal = (row: SalesReport) => {
    setEditData({ ...row });
    setIsEditModalOpen(true);
  };

  const handleUpdateSalesReport = async () => {
    try {
      if (!editData?._id) return;

      const body: any = {
        itemCode: editData.itemCode,
        itemName: editData.itemName,
        quantity: editData.quantity,
        docDate: editData.docDate,
      };

      if ("vlcUploaderCode" in editData) {
        body.vlcUploaderCode = editData.vlcUploaderCode;
      }

      await api.put(
        `/api/sub-admin/update-sales-report/${editData._id}`,
        body,
        {
          
        }
      );

      setIsEditModalOpen(false);
      fetchReports(page, searchText || "");
    } catch (error) {
      console.error("Error updating sales report:", error);
    }
  };

  // Reset page when searchText changes
  useEffect(() => {
    setPage(1);
  }, [searchText]);

  return (
    <>
      <div className="card">
        <div className="card-body">
          <ReportTable<SalesReport>
            id="sub-admin-sales-report"
            columns={(columns.length ? columns : DEFAULT_COLUMNS).filter((c) => c !== "edited")}
            rows={reports}
            loading={loading}
            page={page}
            pageSize={limit}
            total={total}
            onPageChange={setPage}
            onPageSizeChange={(size) => {
              setLimit(size);
              setPage(1);
            }}
            search={searchText ?? ""}
            onSearchChange={setSearchText}
            emptyMessage="No sales reports found."
            renderCell={(col, row) => {
              const value = row[col];
              if (isDateLike(value)) return formatAnyDate(value, col === "uploadedOn");
              // Digit-only strings show as numbers, except codes (keep leading zeros).
              if (typeof value === "string" && value.trim() !== "" && /^[0-9]+$/.test(value)) {
                return col.toLowerCase().includes("code") ? value : Number(value);
              }
              return value ?? "";
            }}
            toolbar={records.toggle}
            extraColumns={[
              recordStatusColumn<SalesReport>(),
              {
                key: "__actions",
                header: "Action",
                sortable: false,
                searchable: false,
                render: (row) => records.buttons(row, { onEdit: () => openEditModal(row) }),
              },
              ...(columns.includes("edited")
                ? [
                    {
                      key: "__history",
                      header: "History",
                      sortable: false,
                      searchable: false,
                      render: (row: SalesReport) =>
                        row.edited ? (
                          <button
                            type="button"
                            className="btn btn-sm btn-soft-info text-nowrap"
                            onClick={() => setSelectedHistory(Array.isArray(row.history) && row.history.length > 0 ? row.history : [])}
                          >
                            <i className="bx bx-history me-1" />
                            View
                          </button>
                        ) : (
                          <span className="text-muted font-size-12">None</span>
                        ),
                    },
                  ]
                : []),
            ]}
          />
        </div>
      </div>

      {records.element}

      {/* HISTORY MODAL */}
      <Modal isOpen={!!selectedHistory} onClose={() => setSelectedHistory(null)} title="Sales report history" size="xl">
        {selectedHistory && selectedHistory.length > 0 ? (
          <RecordsTable
            id="sub-admin-sales-history"
            records={selectedHistory as unknown as Record<string, unknown>[]}
            renderCell={(col, item) =>
              isDateLike(item[col]) ? formatAnyDate(item[col] as string, true) : typeof item[col] === "object" && item[col] !== null ? JSON.stringify(item[col]) : String(item[col] ?? "")
            }
          />
        ) : (
          <p className="text-muted mb-0">No history available.</p>
        )}
      </Modal>

      {/* EDIT MODAL */}
      <Modal
        isOpen={isEditModalOpen}
        onClose={() => setIsEditModalOpen(false)}
        title="Edit sales report"
        size="lg"
        footer={
          <>
            <button type="button" className="btn btn-light" onClick={() => setIsEditModalOpen(false)}>
              Cancel
            </button>
            <button type="button" className="btn btn-primary" onClick={handleUpdateSalesReport}>
              <i className="bx bx-save me-1" /> Save Changes
            </button>
          </>
        }
      >
        {editData && (
          <div className="row">
            <div className="col-md-6">
              <FormField label="Item Code" htmlFor="es-code">
                <input id="es-code" className="form-control" value={editData.itemCode ?? ""} onChange={(e) => setEditData({ ...editData, itemCode: e.target.value })} />
              </FormField>
            </div>
            <div className="col-md-6">
              <FormField label="Item Name" htmlFor="es-name">
                <MaxLengthInput id="es-name" maxLength={120} threshold={20} value={editData.itemName ?? ""} onChange={(e) => setEditData({ ...editData, itemName: e.target.value })} />
              </FormField>
            </div>
            <div className="col-md-6">
              <FormField label="Quantity">
                <TouchSpin value={editData.quantity ?? ""} decimals={2} onChange={(v) => setEditData({ ...editData, quantity: v })} />
              </FormField>
            </div>
            <div className="col-md-6">
              <FormField label="Document Date">
                <DatePicker
                  value={isDateLike(editData.docDate) ? new Date(editData.docDate).toISOString().slice(0, 10) : String(editData.docDate ?? "")}
                  max={new Date().toISOString().slice(0, 10)}
                  onChange={(v) => setEditData({ ...editData, docDate: v })}
                />
              </FormField>
            </div>
            {"vlcUploaderCode" in editData && (
              <div className="col-md-6">
                <FormField label="VLC Uploader Code" htmlFor="es-vlc">
                  <input id="es-vlc" className="form-control" value={editData.vlcUploaderCode ?? ""} onChange={(e) => setEditData({ ...editData, vlcUploaderCode: e.target.value })} />
                </FormField>
              </div>
            )}
          </div>
        )}
      </Modal>

    </>
  );
}

