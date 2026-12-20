/**
 * The 32-character public user ID. The coloured parts link a team together:
 * the Sub Admin's code and the supervisor's code appear in the same colour in
 * their own ID and in the IDs of everyone under them (see App\\Support\\UniqueUserId).
 */
const SUB_ADMIN = "text-primary fw-semibold";
const SUPERVISOR = "text-success fw-semibold";

function parts(id: string): [text: string, className?: string][] {
  switch (id.slice(0, 2)) {
    case "SB":
      return [[id.slice(0, -6)], [id.slice(-6), SUB_ADMIN]];
    case "SP":
      return [[id.slice(0, 2)], [id.slice(2, 8), SUB_ADMIN], [id.slice(8, -6)], [id.slice(-6), SUPERVISOR]];
    case "VN":
      return [[id.slice(0, 2)], [id.slice(2, 8), SUB_ADMIN], [id.slice(8, 14), SUPERVISOR], [id.slice(14)]];
    default:
      return [[id]];
  }
}

export default function UniqueId({ id }: { id?: string | null }) {
  if (!id) return <span className="text-muted">-</span>;
  return (
    <span className="font-monospace font-size-12 text-nowrap text-muted">
      {parts(id).map(([text, className], i) => (
        <span key={i} className={className}>
          {text}
        </span>
      ))}
    </span>
  );
}
