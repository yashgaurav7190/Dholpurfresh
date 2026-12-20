// Asset field definitions and utilities
export const ASSET_FIELDS = {
  ekoDps: "Eko DPS",
  bondKanha: "Bond Kanha",
  ekoBond: "Eko Bond",
  ewsPlatform: "EWS Platform",
  ewsDisplay: "EWS Display",
  battery: "Battery",
  solarPanel: "Solar Panel",
  controller: "Controller",
  aluCan: "Alu Can",
  aluLid: "Alu Lid",
  ssCan: "SS Can",
  ssLid: "SS Lid",
  pvcCan: "PVC Can",
  pvcLid: "PVC Lid",
  charger12V: "Charger 12V",
  keyboard: "Keyboard",
  ssPlunger: "SS Plunger",
  stirrer: "Stirrer",
  thermalPrinter: "Thermal Printer",
} as const;

export const NUMERIC_FIELD_KEYS = Object.keys(ASSET_FIELDS) as Array<
  keyof typeof ASSET_FIELDS
>;

export const TEXT_FIELDS = ["remark"] as const;

export const HIDDEN_COLUMNS = ["_id", "__v", "createdAt", "updatedAt", "uploadedBy"];

export const SPECIAL_COLUMNS = ["dpsCount", "bondCount", "remark"];

export const getInitialAssetState = (subAdminId: string) => ({
  subAdminId,
  ...Object.fromEntries(NUMERIC_FIELD_KEYS.map((key) => [key, 0])),
  remark: "",
});

export const formatDate = (
  value: string | Date | null,
  withTime = false
): string => {
  if (!value) return "";
  const date = new Date(value);
  if (isNaN(date.getTime())) return "";
  return new Intl.DateTimeFormat("en-GB", {
    day: "2-digit",
    month: "short",
    year: "numeric",
    ...(withTime && { hour: "2-digit", minute: "2-digit" }),
  }).format(date);
};

export const getColumnDisplayName = (col: string): string => {
  const nameMap: Record<string, string> = {
    subAdminId: "Sub Admin Details",
    dpsCount: "DPS Count",
    bondCount: "Bond Count",
    uploadedOn: "Uploaded On",
    docDate: "Doc Date",
    history: "History",
  };
  return nameMap[col] || col;
};

export const mergeSpecialColumns = (providedCols: string[]): string[] => {
  const resultCols = providedCols.filter((col) => !HIDDEN_COLUMNS.includes(col));
  SPECIAL_COLUMNS.forEach((col) => {
    if (!resultCols.includes(col)) {
      resultCols.push(col);
    }
  });
  return resultCols;
};
