import RecordsTable from "@/skote/RecordsTable";
import { Modal } from "./Modal";
import { formatDate } from "./utils";

interface HistoryModalProps {
  isOpen: boolean;
  onClose: () => void;
  history: Record<string, unknown>[] | null;
}

export function HistoryModal({ isOpen, onClose, history }: HistoryModalProps) {
  if (!history || history.length === 0) {
    return null;
  }

  return (
    <Modal isOpen={isOpen} onClose={onClose} title="Asset History">
      <RecordsTable
        id="admin-issued-assets-history"
        records={history}
        renderCell={(col, h) =>
          col === "changedOn"
            ? formatDate(h[col] as string | Date | null, true)
            : typeof h[col] === "object"
              ? JSON.stringify(h[col])
              : String(h[col] ?? "")
        }
      />
    </Modal>
  );
}
