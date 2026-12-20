import { useEffect, useState } from "react";
import api from "@/lib/api";
import { FormField, Select2 } from "@/skote/form";

interface ZoneOption {
  _id: number;
  name: string;
  disabled?: boolean;
}

/** Multi-select of the master zones; a Sub Admin needs at least one. Values are zone IDs. */
export default function ZonePicker({ id, value, onChange }: { id: string; value: string[]; onChange: (ids: string[]) => void }) {
  const [zones, setZones] = useState<ZoneOption[]>([]);
  const [state, setState] = useState<"loading" | "ready" | "failed">("loading");

  useEffect(() => {
    let cancelled = false;
    api
      .get("/api/admin/get-all-zones")
      .then((res) => {
        if (cancelled) return;
        setZones(res.data.zones ?? []);
        setState("ready");
      })
      .catch(() => !cancelled && setState("failed"));
    return () => {
      cancelled = true;
    };
  }, []);

  const hint = {
    loading: "Loading zones…",
    failed: "Could not load the zones. Reload the page to try again.",
    ready: zones.length ? "Choose one or more zones." : "No zones yet. Add them in Manage Zones first.",
  }[state];

  return (
    <FormField label="Zones" htmlFor={id} required hint={hint}>
      <Select2
        multiple
        id={id}
        options={zones.filter((z) => !z.disabled || value.includes(String(z._id))).map((z) => ({ value: String(z._id), label: z.name }))}
        value={value}
        onChange={onChange}
        placeholder="Select zone(s)"
        noResultsText="No zones available"
        disabled={state !== "ready"}
      />
    </FormField>
  );
}
