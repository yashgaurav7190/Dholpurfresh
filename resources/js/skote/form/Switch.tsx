/**
 * Skote CSS switch (`input[switch]` + label with on/off text).
 */
interface SwitchProps {
  id: string;
  checked: boolean;
  onChange: (checked: boolean) => void;
  tone?: "none" | "default" | "primary" | "success" | "info" | "warning" | "danger" | "dark";
  onLabel?: string;
  offLabel?: string;
  disabled?: boolean;
}

export default function Switch({ id, checked, onChange, tone = "success", onLabel = "Yes", offLabel = "No", disabled }: SwitchProps) {
  const attrs = { switch: tone } as Record<string, string>;
  return (
    <>
      <input type="checkbox" id={id} {...attrs} checked={checked} disabled={disabled} onChange={(e) => onChange(e.target.checked)} />
      <label htmlFor={id} data-on-label={onLabel} data-off-label={offLabel} className="mb-0" />
    </>
  );
}
