import { useEffect, type ReactNode } from "react";

interface ModalProps {
  /** Either prop opens the modal (`open` is used by older screens). */
  isOpen?: boolean;
  open?: boolean;
  onClose: () => void;
  title?: ReactNode;
  footer?: ReactNode;
  size?: "sm" | "lg" | "xl";
  /** Extra classes for .modal-content */
  className?: string;
  children: ReactNode;
  showCloseButton?: boolean;
  isFullscreen?: boolean;
}

/**
 * Bootstrap 5 / Skote modal rendered by React (no bootstrap.js): centered,
 * scrollable body, closes on Esc and backdrop click.
 */
export const Modal: React.FC<ModalProps> = ({
  isOpen,
  open,
  onClose,
  title,
  footer,
  size,
  className = "",
  children,
  showCloseButton = true,
  isFullscreen = false,
}) => {
  const visible = Boolean(isOpen ?? open);

  useEffect(() => {
    if (!visible) return;
    const onKey = (e: KeyboardEvent) => e.key === "Escape" && onClose();
    document.addEventListener("keydown", onKey);
    document.body.classList.add("modal-open");
    return () => {
      document.removeEventListener("keydown", onKey);
      document.body.classList.remove("modal-open");
    };
  }, [visible, onClose]);

  if (!visible) return null;

  return (
    <>
      <div
        className="modal fade show d-block"
        tabIndex={-1}
        role="dialog"
        aria-modal="true"
        onMouseDown={(e) => {
          if (e.target === e.currentTarget) onClose();
        }}
      >
        <div
          className={`modal-dialog modal-dialog-centered modal-dialog-scrollable ${size ? `modal-${size}` : ""} ${
            isFullscreen ? "modal-fullscreen" : ""
          }`}
        >
          <div className={`modal-content ${className}`}>
            {(title || showCloseButton) && (
              <div className="modal-header">
                {title && <h5 className="modal-title">{title}</h5>}
                {showCloseButton && <button type="button" className="btn-close" aria-label="Close" onClick={onClose} />}
              </div>
            )}
            <div className="modal-body">{children}</div>
            {footer && <div className="modal-footer">{footer}</div>}
          </div>
        </div>
      </div>
      <div className="modal-backdrop fade show" />
    </>
  );
};

export default Modal;
