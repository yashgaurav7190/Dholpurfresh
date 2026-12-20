import { useRef, useState } from "react";

/**
 * Skote "Form File Upload" dropzone: drag & drop or click, with a preview
 * row for the chosen file. Single file.
 */
interface FileDropzoneProps {
  file: File | null;
  onChange: (file: File | null) => void;
  accept?: string;
  hint?: string;
  disabled?: boolean;
  /** Bump to clear the native input after a successful upload. */
  resetKey?: number;
}

function size(bytes: number) {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / 1024 / 1024).toFixed(2)} MB`;
}

export default function FileDropzone({ file, onChange, accept = ".xls,.xlsx", hint = "Excel files (.xls, .xlsx)", disabled = false, resetKey }: FileDropzoneProps) {
  const inputRef = useRef<HTMLInputElement>(null);
  const [dragging, setDragging] = useState(false);

  return (
    <div>
      <div
        className={`dropzone df-dropzone ${dragging ? "df-dropzone-active" : ""} ${disabled ? "opacity-50" : ""}`}
        role="button"
        tabIndex={0}
        onClick={() => !disabled && inputRef.current?.click()}
        onKeyDown={(e) => (e.key === "Enter" || e.key === " ") && !disabled && inputRef.current?.click()}
        onDragOver={(e) => {
          e.preventDefault();
          setDragging(true);
        }}
        onDragLeave={() => setDragging(false)}
        onDrop={(e) => {
          e.preventDefault();
          setDragging(false);
          if (!disabled && e.dataTransfer.files[0]) onChange(e.dataTransfer.files[0]);
        }}
      >
        <input
          key={resetKey}
          ref={inputRef}
          type="file"
          accept={accept}
          className="d-none"
          disabled={disabled}
          onChange={(e) => onChange(e.target.files?.[0] ?? null)}
        />
        <div className="dz-message needsclick">
          <div className="mb-3">
            <i className="display-4 text-muted bx bxs-cloud-upload" />
          </div>
          <h4>Drop a file here or click to upload.</h4>
          <p className="text-muted font-size-13 mb-0">{hint}</p>
        </div>
      </div>

      {file && (
        <div className="card mt-2 mb-0 shadow-none border dz-processing dz-image-preview dz-success dz-complete">
          <div className="p-2">
            <div className="row align-items-center">
              <div className="col-auto">
                <div className="avatar-sm">
                  <span className="avatar-title rounded bg-success-subtle text-success font-size-20">
                    <i className="bx bx-spreadsheet" />
                  </span>
                </div>
              </div>
              <div className="col">
                <span className="text-muted fw-bold d-block text-truncate">{file.name}</span>
                <p className="mb-0 font-size-12 text-muted">{size(file.size)}</p>
              </div>
              <div className="col-auto">
                <button
                  type="button"
                  className="btn btn-sm btn-soft-danger"
                  onClick={() => {
                    onChange(null);
                    if (inputRef.current) inputRef.current.value = "";
                  }}
                  title="Remove file"
                >
                  <i className="bx bx-x" />
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
