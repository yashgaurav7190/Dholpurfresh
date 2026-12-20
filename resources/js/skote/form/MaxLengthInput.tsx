import { useState, type InputHTMLAttributes, type TextareaHTMLAttributes } from "react";

/**
 * Bootstrap MaxLength (Skote "Form Advanced"): shows a "used / max" badge
 * while focused once the remaining characters reach `threshold`.
 */
type Common = { maxLength: number; threshold?: number; invalid?: boolean };
type InputProps = Common & { textarea?: false } & Omit<InputHTMLAttributes<HTMLInputElement>, "maxLength">;
type AreaProps = Common & { textarea: true } & Omit<TextareaHTMLAttributes<HTMLTextAreaElement>, "maxLength">;

export default function MaxLengthInput(props: InputProps | AreaProps) {
  const { maxLength, threshold = maxLength, invalid, textarea, className = "", ...rest } = props as InputProps & { textarea?: boolean };
  const [focused, setFocused] = useState(false);
  const length = String(rest.value ?? "").length;
  const show = focused && maxLength - length <= threshold;
  const full = length >= maxLength;

  const common = {
    ...rest,
    maxLength,
    className: `form-control ${invalid ? "is-invalid" : ""} ${className}`,
    onFocus: (e: React.FocusEvent<HTMLInputElement & HTMLTextAreaElement>) => {
      setFocused(true);
      rest.onFocus?.(e as never);
    },
    onBlur: (e: React.FocusEvent<HTMLInputElement & HTMLTextAreaElement>) => {
      setFocused(false);
      rest.onBlur?.(e as never);
    },
  };

  return (
    <div className="position-relative df-maxlength">
      {textarea ? <textarea {...(common as TextareaHTMLAttributes<HTMLTextAreaElement>)} /> : <input {...(common as InputHTMLAttributes<HTMLInputElement>)} />}
      {show && (
        <span className={`badge ${full ? "bg-danger" : "bg-success"} bootstrap-maxlength df-maxlength-badge`}>
          {length} / {maxLength}
        </span>
      )}
    </div>
  );
}
