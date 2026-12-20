import { ReactNode } from "react";

interface ButtonProps {
  children: ReactNode; // Button text or content
  size?: "sm" | "md" | "lg";
  variant?: "primary" | "outline" | "secondary" | "success" | "danger" | "light" | "soft-primary";
  startIcon?: ReactNode; // Icon before the text
  endIcon?: ReactNode; // Icon after the text
  onClick?: () => void; // Click handler
  disabled?: boolean; // Disabled state
  className?: string; // Extra classes
  /** Like a plain <button>: submits when inside a form unless type="button". */
  type?: "button" | "submit";
}

/** Skote (Bootstrap) button. */
const Button: React.FC<ButtonProps> = ({
  children,
  size = "md",
  variant = "primary",
  startIcon,
  endIcon,
  onClick,
  className = "",
  disabled = false,
  type,
}) => {
  const variantClass = variant === "outline" ? "btn-outline-secondary" : `btn-${variant}`;
  const sizeClass = size === "sm" ? "btn-sm" : size === "lg" ? "btn-lg" : "";

  return (
    <button
      type={type}
      className={`btn ${variantClass} ${sizeClass} d-inline-flex align-items-center justify-content-center gap-2 ${className}`}
      onClick={onClick}
      disabled={disabled}
    >
      {startIcon && <span className="d-inline-flex">{startIcon}</span>}
      {children}
      {endIcon && <span className="d-inline-flex">{endIcon}</span>}
    </button>
  );
};

export default Button;
