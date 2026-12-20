import { useEffect } from "react";

/** Bootstrap toast in the top-right corner; auto-hides after 4 s. */
export default function Toast({ message, type = "success", onClose }: { message: string; type?: "success" | "error"; onClose: () => void }) {
  useEffect(() => {
    if (!message) return;
    const t = setTimeout(onClose, 4000);
    return () => clearTimeout(t);
  }, [message, onClose]);

  if (!message) return null;
  return (
    <div className="toast-container position-fixed top-0 end-0 p-3 df-toast-container">
      <div className={`toast show align-items-center text-white border-0 ${type === "success" ? "bg-success" : "bg-danger"}`} role="alert" aria-live="assertive" aria-atomic="true">
        <div className="d-flex">
          <div className="toast-body">
            <i className={`mdi ${type === "success" ? "mdi-check-circle-outline" : "mdi-alert-circle-outline"} me-2`} />
            {message}
          </div>
          <button type="button" className="btn-close btn-close-white me-2 m-auto" aria-label="Close" onClick={onClose} />
        </div>
      </div>
    </div>
  );
}
