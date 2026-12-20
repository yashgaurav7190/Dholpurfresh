interface ComponentCardProps {
  title: string;
  children: React.ReactNode;
  className?: string; // Additional custom classes for styling
  desc?: string; // Description text
}

/** Skote card with a title and optional description. */
const ComponentCard: React.FC<ComponentCardProps> = ({ title, children, className = "", desc = "" }) => {
  return (
    <div className={`card ${className}`}>
      <div className="card-body">
        <h4 className="card-title">{title}</h4>
        {desc && <p className="card-title-desc">{desc}</p>}
        <div className="df-stack df-card-content">{children}</div>
      </div>
    </div>
  );
};

export default ComponentCard;
