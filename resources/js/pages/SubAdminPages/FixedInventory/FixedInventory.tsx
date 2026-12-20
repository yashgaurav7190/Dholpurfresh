import { useEffect, useState } from "react";
import api from "@/lib/api";
import DataTable from "@/skote/DataTable";
import { RecordStatus } from "@/skote/recordActions";
import RecordsTable from "@/skote/RecordsTable";
import ComponentCard from "../../../components/common/ComponentCard";
import Input from "../../../components/form/input/InputField";
import Button from "../../../components/ui/button/Button";

interface Item {
  itemName: string;
  issuedQuantity: number;
  usedQuantity: number;
  disabled?: boolean;
  history?: { action: string; quantity?: number; changedOn?: string; note?: string }[];
}

export default function FixedInventory() {
  const [items, setItems] = useState<Item[]>([]);
  const [selected, setSelected] = useState<Item | null>(null);
  const [quantity, setQuantity] = useState(1);
  const [note, setNote] = useState("");
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");
  const [uploadedRows, setUploadedRows] = useState<Record<string, string>[]>([]);

  const load = async () => {
    const response = await api.get(`/api/sub-admin/fixed-inventory`);
    setItems(response.data.data.items || []);
    setUploadedRows(response.data.data.uploadedRows || []);
  };
  useEffect(() => { load().catch(() => setError("Failed to load Fixed Inventory.")); }, []);

  const useItem = async () => {
    if (!selected) return;
    try {
      const response = await api.post(`/api/sub-admin/fixed-inventory/use`, { itemName: selected.itemName, quantity, note });
      setItems(response.data.data.items || []);
      setSelected(null); setQuantity(1); setNote(""); setMessage("Inventory usage recorded.");
    } catch (requestError: any) { setError(requestError.response?.data?.message || "Failed to record usage."); }
  };

  return (
    <div className="df-stack">
      <ComponentCard title="Fixed Inventory" desc="View stock issued by Admin and record usage.">
        {message && <div className="alert alert-success mb-0">{message}</div>}
        {error && <div className="alert alert-danger mb-0">{error}</div>}
        <DataTable<Item>
          id="sub-admin-fixed-inventory"
          rows={items}
          rowKey={(item) => item.itemName}
          emptyMessage="No Fixed Inventory issued yet."
          columns={[
            { key: "itemName", header: "Item", hideable: false },
            { key: "issuedQuantity", header: "Issued", align: "end" },
            { key: "usedQuantity", header: "Used", align: "end" },
            {
              key: "remaining",
              header: "Remaining",
              align: "end",
              value: (item) => item.issuedQuantity - item.usedQuantity,
              render: (item) => {
                const left = item.issuedQuantity - item.usedQuantity;
                return <span className={`fw-semibold ${left > 0 ? "text-success" : "text-danger"}`}>{left}</span>;
              },
            },
            { key: "disabled", header: "Status", value: (item) => (item.disabled ? "Disabled" : "Enabled"), render: (item) => <RecordStatus disabled={item.disabled} /> },
            {
              key: "__use",
              header: "History",
              sortable: false,
              searchable: false,
              render: (item) => (
                <button type="button" className="btn btn-sm btn-soft-primary text-nowrap" onClick={() => setSelected(item)}>
                  <i className="bx bx-log-out-circle me-1" />
                  Use / View
                </button>
              ),
            },
          ]}
        />
      </ComponentCard>

      {uploadedRows.length > 0 && (
        <ComponentCard title="Uploaded Fixed Inventory Report">
          <RecordsTable id="sub-admin-fixed-inventory-upload" compact={false} records={uploadedRows} renderCell={(col, row) => String(row[col] || "-")} />
        </ComponentCard>
      )}

      {selected && (
        <ComponentCard title={`Use ${selected.itemName}`} desc={`Remaining: ${selected.issuedQuantity - selected.usedQuantity}`}>
          <div className="row g-3">
            <div className="col-md-4">
              <Input
                type="number"
                min="1"
                max={String(selected.issuedQuantity - selected.usedQuantity)}
                value={quantity}
                onChange={(event) => setQuantity(Number(event.target.value))}
              />
            </div>
            <div className="col-md-8">
              <Input value={note} placeholder="Note (optional)" onChange={(event) => setNote(event.target.value)} />
            </div>
          </div>
          <div className="d-flex gap-2">
            <Button onClick={useItem} disabled={selected.disabled}>Record Usage</Button>
            <Button variant="outline" onClick={() => setSelected(null)}>
              Cancel
            </Button>
          </div>
          <div>
            <h5 className="font-size-14 mb-2">History</h5>
            <RecordsTable
              id="sub-admin-fixed-inventory-history"
              records={(selected.history ?? []) as unknown as Record<string, unknown>[]}
              hidden={["_id", "changedBy"]}
              renderCell={(col, row) => (col === "changedOn" && row[col] ? new Date(String(row[col])).toLocaleString() : String(row[col] ?? "-"))}
            />
          </div>
        </ComponentCard>
      )}
    </div>
  );
}
