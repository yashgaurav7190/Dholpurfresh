import type { InputHTMLAttributes } from "react";

/** Text input with a leading Boxicons icon (Bootstrap input-group). */
export default function IconInput({ icon, invalid, className = "", ...rest }: { icon: string; invalid?: boolean } & InputHTMLAttributes<HTMLInputElement>) {
  return (
    <div className="input-group">
      <span className="input-group-text">
        <i className={`bx ${icon}`} />
      </span>
      <input className={`form-control ${invalid ? "is-invalid" : ""} ${className}`} {...rest} />
    </div>
  );
}
