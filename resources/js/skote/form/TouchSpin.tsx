/**
 * Bootstrap TouchSpin (Skote "Form Advanced"): number input with − / +
 * buttons, optional prefix/postfix. Value is kept as a string so the field
 * can be empty while typing.
 */
interface TouchSpinProps {
  value: string | number;
  onChange: (value: string) => void;
  min?: number;
  max?: number;
  step?: number;
  decimals?: number;
  prefix?: string;
  postfix?: string;
  disabled?: boolean;
  invalid?: boolean;
  id?: string;
  placeholder?: string;
}

export default function TouchSpin({
  value,
  onChange,
  min = 0,
  max = Number.MAX_SAFE_INTEGER,
  step = 1,
  decimals = 0,
  prefix,
  postfix,
  disabled = false,
  invalid = false,
  id,
  placeholder,
}: TouchSpinProps) {
  const current = value === "" || value === null || value === undefined ? NaN : Number(value);

  const bump = (dir: 1 | -1) => {
    const base = Number.isNaN(current) ? (dir === 1 ? min - step : min + step) : current;
    const next = Math.min(max, Math.max(min, base + dir * step));
    onChange(next.toFixed(decimals));
  };

  return (
    <div className="input-group bootstrap-touchspin bootstrap-touchspin-injected">
      <span className="input-group-btn input-group-prepend">
        <button className="btn btn-primary bootstrap-touchspin-down" type="button" tabIndex={-1} disabled={disabled || current <= min} onClick={() => bump(-1)} aria-label="Decrease">
          −
        </button>
      </span>
      {prefix && (
        <span className="input-group-addon bootstrap-touchspin-prefix input-group-prepend">
          <span className="input-group-text">{prefix}</span>
        </span>
      )}
      <input
        id={id}
        type="text"
        inputMode={decimals > 0 ? "decimal" : "numeric"}
        className={`form-control ${invalid ? "is-invalid" : ""}`}
        value={value}
        placeholder={placeholder}
        disabled={disabled}
        onChange={(e) => {
          const v = e.target.value;
          if (v === "" || /^-?\d*(\.\d*)?$/.test(v)) onChange(v);
        }}
        onBlur={() => {
          if (!Number.isNaN(current)) onChange(Math.min(max, Math.max(min, current)).toFixed(decimals));
        }}
        onKeyDown={(e) => {
          if (e.key === "ArrowUp") {
            e.preventDefault();
            bump(1);
          }
          if (e.key === "ArrowDown") {
            e.preventDefault();
            bump(-1);
          }
        }}
      />
      {postfix && (
        <span className="input-group-addon bootstrap-touchspin-postfix input-group-append">
          <span className="input-group-text">{postfix}</span>
        </span>
      )}
      <span className="input-group-btn input-group-append">
        <button className="btn btn-primary bootstrap-touchspin-up" type="button" tabIndex={-1} disabled={disabled || current >= max} onClick={() => bump(1)} aria-label="Increase">
          +
        </button>
      </span>
    </div>
  );
}
