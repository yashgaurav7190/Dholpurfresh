import { useEffect, useMemo, useRef, useState, type KeyboardEvent } from "react";

/**
 * Select2 (Skote "Form Advanced") in React. Renders the same DOM classes as
 * the jQuery plugin, so Skote's select2 styles apply unchanged.
 */
export interface SelectOption {
  value: string;
  label: string;
  group?: string;
  disabled?: boolean;
}

interface BaseProps {
  options: SelectOption[];
  placeholder?: string;
  /** Show the search box (single) / allow typing (multiple). Default true. */
  searchable?: boolean;
  disabled?: boolean;
  invalid?: boolean;
  id?: string;
  /** Show an × to clear a single selection. */
  allowClear?: boolean;
  noResultsText?: string;
  /** Server-side search: called as the user types; options are not filtered locally. */
  onQueryChange?: (query: string) => void;
  loading?: boolean;
}

interface SingleProps extends BaseProps {
  multiple?: false;
  value: string;
  onChange: (value: string) => void;
}

interface MultipleProps extends BaseProps {
  multiple: true;
  value: string[];
  onChange: (value: string[]) => void;
}

export type Select2Props = SingleProps | MultipleProps;

export default function Select2(props: Select2Props) {
  const { options, placeholder = "Select", searchable = true, disabled = false, invalid = false, id, allowClear = false, noResultsText = "No results found", onQueryChange, loading = false } = props;
  const multiple = props.multiple === true;
  const selected: string[] = multiple ? (props.value as string[]) : props.value ? [props.value as string] : [];

  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState("");
  const [highlight, setHighlight] = useState(0);
  const rootRef = useRef<HTMLSpanElement>(null);
  const searchRef = useRef<HTMLInputElement & HTMLTextAreaElement>(null);
  const listRef = useRef<HTMLUListElement>(null);

  const filtered = useMemo(() => {
    const q = query.trim().toLowerCase();
    if (onQueryChange) return options;
    return options.filter((o) => !q || o.label.toLowerCase().includes(q) || o.value.toLowerCase().includes(q));
  }, [options, query, onQueryChange]);

  const selectable = filtered.filter((o) => !o.disabled);

  useEffect(() => {
    const close = (e: MouseEvent) => {
      if (rootRef.current && !rootRef.current.contains(e.target as Node)) {
        setOpen(false);
        setQuery("");
      }
    };
    document.addEventListener("mousedown", close);
    return () => document.removeEventListener("mousedown", close);
  }, []);

  useEffect(() => {
    if (open) {
      setHighlight(0);
      searchRef.current?.focus();
    }
  }, [open]);

  useEffect(() => {
    listRef.current?.querySelector(".select2-results__option--highlighted")?.scrollIntoView({ block: "nearest" });
  }, [highlight]);

  const choose = (option: SelectOption) => {
    if (option.disabled) return;
    if (multiple) {
      const current = props.value as string[];
      const next = current.includes(option.value) ? current.filter((v) => v !== option.value) : [...current, option.value];
      (props.onChange as (v: string[]) => void)(next);
      setQuery("");
      searchRef.current?.focus();
    } else {
      (props.onChange as (v: string) => void)(option.value);
      setOpen(false);
      setQuery("");
    }
  };

  const remove = (value: string) => {
    if (multiple) (props.onChange as (v: string[]) => void)((props.value as string[]).filter((v) => v !== value));
    else (props.onChange as (v: string) => void)("");
  };

  const onKeyDown = (e: KeyboardEvent) => {
    if (disabled) return;
    if (!open && (e.key === "Enter" || e.key === " " || e.key === "ArrowDown")) {
      e.preventDefault();
      setOpen(true);
      return;
    }
    if (!open) return;
    if (e.key === "ArrowDown") {
      e.preventDefault();
      setHighlight((h) => Math.min(h + 1, selectable.length - 1));
    } else if (e.key === "ArrowUp") {
      e.preventDefault();
      setHighlight((h) => Math.max(h - 1, 0));
    } else if (e.key === "Enter") {
      e.preventDefault();
      if (selectable[highlight]) choose(selectable[highlight]);
    } else if (e.key === "Escape") {
      setOpen(false);
      setQuery("");
    } else if (e.key === "Backspace" && multiple && query === "" && selected.length) {
      remove(selected[selected.length - 1]);
    }
  };

  const labelOf = (value: string) => options.find((o) => o.value === value)?.label ?? value;

  // Group options while keeping their order.
  const groups: { name?: string; items: SelectOption[] }[] = [];
  for (const option of filtered) {
    const last = groups[groups.length - 1];
    if (last && last.name === option.group) last.items.push(option);
    else groups.push({ name: option.group, items: [option] });
  }

  let index = -1;
  const renderOption = (option: SelectOption) => {
    if (!option.disabled) index += 1;
    const myIndex = index;
    const isSelected = selected.includes(option.value);
    return (
      <li
        key={option.value}
        className={`select2-results__option ${option.disabled ? "select2-results__option--disabled" : "select2-results__option--selectable"} ${
          !option.disabled && myIndex === highlight ? "select2-results__option--highlighted" : ""
        } ${isSelected ? "select2-results__option--selected" : ""}`}
        role="option"
        aria-selected={isSelected}
        aria-disabled={option.disabled}
        onMouseEnter={() => !option.disabled && setHighlight(myIndex)}
        onMouseDown={(e) => {
          e.preventDefault();
          choose(option);
        }}
      >
        {option.label}
      </li>
    );
  };

  return (
    <span
      ref={rootRef}
      id={id}
      className={`select2 select2-container select2-container--default ${open ? "select2-container--open select2-container--below" : ""} ${
        disabled ? "select2-container--disabled" : ""
      } ${invalid ? "df-select2-invalid" : ""}`}
      dir="ltr"
      style={{ width: "100%" }}
    >
      <span className="selection">
        {multiple ? (
          <span
            className="select2-selection select2-selection--multiple"
            role="combobox"
            aria-expanded={open}
            aria-disabled={disabled}
            onClick={() => !disabled && setOpen(true)}
          >
            <ul className="select2-selection__rendered">
              {selected.map((value) => (
                <li key={value} className="select2-selection__choice" title={labelOf(value)}>
                  <button
                    type="button"
                    className="select2-selection__choice__remove"
                    tabIndex={-1}
                    aria-label="Remove item"
                    onMouseDown={(e) => {
                      e.preventDefault();
                      e.stopPropagation();
                      if (!disabled) remove(value);
                    }}
                  >
                    <span aria-hidden="true">×</span>
                  </button>
                  <span className="select2-selection__choice__display">{labelOf(value)}</span>
                </li>
              ))}
            </ul>
            <span className="select2-search select2-search--inline">
              <textarea
                ref={searchRef}
                className="select2-search__field"
                rows={1}
                placeholder={selected.length ? "" : placeholder}
                value={query}
                disabled={disabled}
                readOnly={!searchable}
                onChange={(e) => {
                  setQuery(e.target.value);
                  setOpen(true);
                }}
                onKeyDown={onKeyDown}
                aria-label="Search"
                style={{ width: selected.length ? `${Math.max(1, query.length + 1)}em` : "100%" }}
              />
            </span>
          </span>
        ) : (
          <span
            className="select2-selection select2-selection--single"
            role="combobox"
            tabIndex={disabled ? -1 : 0}
            aria-expanded={open}
            aria-disabled={disabled}
            onClick={() => !disabled && setOpen((v) => !v)}
            onKeyDown={onKeyDown}
          >
            <span className="select2-selection__rendered" title={selected[0] ? labelOf(selected[0]) : placeholder}>
              {allowClear && selected[0] && !disabled && (
                <span
                  className="select2-selection__clear"
                  aria-label="Clear"
                  onMouseDown={(e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    remove(selected[0]);
                  }}
                >
                  ×
                </span>
              )}
              {selected[0] ? labelOf(selected[0]) : <span className="select2-selection__placeholder">{placeholder}</span>}
            </span>
            <span className="select2-selection__arrow" role="presentation">
              <b role="presentation" />
            </span>
          </span>
        )}
      </span>

      {open && (
        <span className="select2-dropdown select2-dropdown--below df-select2-dropdown">
          {!multiple && searchable && (
            <span className="select2-search select2-search--dropdown">
              <input
                ref={searchRef}
                className="select2-search__field"
                type="search"
                value={query}
                onChange={(e) => {
                  setQuery(e.target.value);
                  setHighlight(0);
                  onQueryChange?.(e.target.value);
                }}
                onKeyDown={onKeyDown}
                aria-label="Search"
                autoComplete="off"
              />
            </span>
          )}
          <span className="select2-results">
            <ul className="select2-results__options" role="listbox" ref={listRef}>
              {loading && <li className="select2-results__option select2-results__message">Searching…</li>}
              {!loading && filtered.length === 0 && <li className="select2-results__option select2-results__message">{noResultsText}</li>}
              {groups.map((group, gi) =>
                group.name ? (
                  <li key={`g-${gi}`} className="select2-results__option select2-results__option--group" role="group">
                    <strong className="select2-results__group">{group.name}</strong>
                    <ul className="select2-results__options select2-results__options--nested">{group.items.map(renderOption)}</ul>
                  </li>
                ) : (
                  group.items.map(renderOption)
                ),
              )}
            </ul>
          </span>
        </span>
      )}
    </span>
  );
}
