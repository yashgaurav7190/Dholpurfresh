import { useState } from "react";
import Select2 from "@/skote/form/Select2";

interface Option {
  value: string;
  text: string;
}

interface MultiSelectProps {
  label?: string;
  placeholder?: string;
  options: Option[];
  defaultSelected?: string[];
  /** Controlled value (optional). */
  value?: string[];
  onChange?: (selected: string[]) => void;
  disabled?: boolean;
}

/** Multiple select as Skote Select2 (multiple). */
const MultiSelect: React.FC<MultiSelectProps> = ({ label, placeholder, options, defaultSelected = [], value, onChange, disabled = false }) => {
  const [internal, setInternal] = useState<string[]>(defaultSelected);
  const selected = value ?? internal;

  return (
    <Select2
      multiple
      options={options.map((o) => ({ value: o.value, label: o.text }))}
      value={selected}
      placeholder={placeholder ?? label ?? "Choose ..."}
      disabled={disabled}
      onChange={(next) => {
        setInternal(next);
        onChange?.(next);
      }}
    />
  );
};

export default MultiSelect;
