import { useEffect, useRef, useState } from "react";

/**
 * Bootstrap Datepicker (Skote "Form Advanced") in React: an input-group with
 * a calendar icon and the bootstrap-datepicker dropdown (days / months /
 * years). Value is an ISO date string "YYYY-MM-DD" (or "").
 */
interface DatePickerProps {
  value: string;
  onChange: (value: string) => void;
  placeholder?: string;
  min?: string;
  max?: string;
  disabled?: boolean;
  invalid?: boolean;
  id?: string;
  /** Show "Clear" (default true). */
  clearable?: boolean;
}

const MONTHS = ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"];
const DOW = ["Su", "Mo", "Tu", "We", "Th", "Fr", "Sa"];

function parse(value: string): Date | null {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(value ?? "");
  return m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : null;
}

function iso(d: Date): string {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
}

/** Skote's display format: "dd M, yyyy" (e.g. 08 Sep, 2025). */
export function formatDisplayDate(value: string): string {
  const d = parse(value);
  return d ? `${String(d.getDate()).padStart(2, "0")} ${MONTHS[d.getMonth()].slice(0, 3)}, ${d.getFullYear()}` : "";
}

export default function DatePicker({
  value,
  onChange,
  placeholder = "dd M, yyyy",
  min,
  max,
  disabled = false,
  invalid = false,
  id,
  clearable = true,
}: DatePickerProps) {
  const selected = parse(value);
  const minDate = min ? parse(min) : null;
  const maxDate = max ? parse(max) : null;
  const [open, setOpen] = useState(false);
  const [view, setView] = useState<"days" | "months" | "years">("days");
  const [cursor, setCursor] = useState<Date>(() => selected ?? new Date());
  const rootRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    const close = (e: MouseEvent) => {
      if (rootRef.current && !rootRef.current.contains(e.target as Node)) setOpen(false);
    };
    document.addEventListener("mousedown", close);
    return () => document.removeEventListener("mousedown", close);
  }, []);

  const openPicker = () => {
    if (disabled) return;
    setCursor(selected ?? new Date());
    setView("days");
    setOpen(true);
  };

  const outOfRange = (d: Date) => (minDate !== null && d < minDate) || (maxDate !== null && d > maxDate);

  const pick = (d: Date) => {
    if (outOfRange(d)) return;
    onChange(iso(d));
    setOpen(false);
  };

  const today = new Date();
  const year = cursor.getFullYear();
  const month = cursor.getMonth();

  // 6-week grid starting on Sunday.
  const first = new Date(year, month, 1);
  const start = new Date(year, month, 1 - first.getDay());
  const weeks: Date[][] = [];
  for (let w = 0; w < 6; w++) {
    weeks.push(Array.from({ length: 7 }, (_, i) => new Date(start.getFullYear(), start.getMonth(), start.getDate() + w * 7 + i)));
  }

  const decadeStart = Math.floor(year / 10) * 10;

  const head = (label: string, onPrev: () => void, onNext: () => void, onSwitch?: () => void) => (
    <thead>
      <tr>
        <th className="prev" onClick={onPrev}>
          «
        </th>
        <th colSpan={5} className="datepicker-switch" onClick={onSwitch}>
          {label}
        </th>
        <th className="next" onClick={onNext}>
          »
        </th>
      </tr>
    </thead>
  );

  return (
    <div className="input-group df-datepicker" ref={rootRef}>
      <input
        id={id}
        type="text"
        readOnly
        className={`form-control ${invalid ? "is-invalid" : ""}`}
        placeholder={placeholder}
        value={formatDisplayDate(value)}
        onClick={openPicker}
        onKeyDown={(e) => {
          if (e.key === "Enter" || e.key === "ArrowDown") openPicker();
          if (e.key === "Escape") setOpen(false);
          if ((e.key === "Backspace" || e.key === "Delete") && clearable) onChange("");
        }}
        disabled={disabled}
      />
      <span className="input-group-text" onClick={openPicker} role="button" aria-label="Open calendar">
        <i className="mdi mdi-calendar" />
      </span>

      {open && (
        <div className="datepicker datepicker-dropdown dropdown-menu datepicker-orient-left datepicker-orient-bottom df-datepicker-menu">
          {view === "days" && (
            <div className="datepicker-days">
              <table className="table-condensed">
                {head(
                  `${MONTHS[month]} ${year}`,
                  () => setCursor(new Date(year, month - 1, 1)),
                  () => setCursor(new Date(year, month + 1, 1)),
                  () => setView("months"),
                )}
                <tbody>
                  <tr>
                    {DOW.map((d) => (
                      <th key={d} className="dow">
                        {d}
                      </th>
                    ))}
                  </tr>
                  {weeks.map((week, wi) => (
                    <tr key={wi}>
                      {week.map((d) => {
                        const cls = [
                          "day",
                          d < first ? "old" : "",
                          d > new Date(year, month + 1, 0) ? "new" : "",
                          iso(d) === iso(today) ? "today" : "",
                          selected && iso(d) === iso(selected) ? "active" : "",
                          outOfRange(d) ? "disabled" : "",
                        ]
                          .filter(Boolean)
                          .join(" ");
                        return (
                          <td key={iso(d)} className={cls} onClick={() => pick(d)}>
                            {d.getDate()}
                          </td>
                        );
                      })}
                    </tr>
                  ))}
                </tbody>
                <tfoot>
                  <tr>
                    <th colSpan={7} className="today" style={{ display: "table-cell" }} onClick={() => pick(new Date())}>
                      Today
                    </th>
                  </tr>
                  {clearable && (
                    <tr>
                      <th
                        colSpan={7}
                        className="clear"
                        style={{ display: "table-cell" }}
                        onClick={() => {
                          onChange("");
                          setOpen(false);
                        }}
                      >
                        Clear
                      </th>
                    </tr>
                  )}
                </tfoot>
              </table>
            </div>
          )}

          {view === "months" && (
            <div className="datepicker-months">
              <table className="table-condensed">
                {head(String(year), () => setCursor(new Date(year - 1, month, 1)), () => setCursor(new Date(year + 1, month, 1)), () => setView("years"))}
                <tbody>
                  <tr>
                    <td colSpan={7}>
                      {MONTHS.map((name, i) => (
                        <span
                          key={name}
                          className={`month ${selected && selected.getFullYear() === year && selected.getMonth() === i ? "active" : ""}`}
                          onClick={() => {
                            setCursor(new Date(year, i, 1));
                            setView("days");
                          }}
                        >
                          {name.slice(0, 3)}
                        </span>
                      ))}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          )}

          {view === "years" && (
            <div className="datepicker-years">
              <table className="table-condensed">
                {head(`${decadeStart}-${decadeStart + 9}`, () => setCursor(new Date(year - 10, month, 1)), () => setCursor(new Date(year + 10, month, 1)))}
                <tbody>
                  <tr>
                    <td colSpan={7}>
                      {Array.from({ length: 12 }, (_, i) => decadeStart - 1 + i).map((y, i) => (
                        <span
                          key={y}
                          className={`year ${i === 0 ? "old" : i === 11 ? "new" : ""} ${selected && selected.getFullYear() === y ? "active" : ""}`}
                          onClick={() => {
                            setCursor(new Date(y, month, 1));
                            setView("months");
                          }}
                        >
                          {y}
                        </span>
                      ))}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          )}
        </div>
      )}
    </div>
  );
}
