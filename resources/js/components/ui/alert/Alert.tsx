import { Link } from "react-router";

interface AlertProps {
  variant: "success" | "error" | "warning" | "info"; // Alert type
  title: string; // Title of the alert
  message: string; // Message of the alert
  showLink?: boolean; // Whether to show the "Learn More" link
  linkHref?: string; // Link URL
  linkText?: string; // Link text
}

const STYLES = {
  success: { cls: "alert-success", icon: "mdi-check-all" },
  error: { cls: "alert-danger", icon: "mdi-block-helper" },
  warning: { cls: "alert-warning", icon: "mdi-alert-outline" },
  info: { cls: "alert-info", icon: "mdi-alert-circle-outline" },
} as const;

/** Skote alert with icon, title and message. */
const Alert: React.FC<AlertProps> = ({ variant, title, message, showLink = false, linkHref = "#", linkText = "Learn more" }) => {
  const style = STYLES[variant];

  return (
    <div className={`alert ${style.cls} d-flex align-items-start mb-0`} role="alert">
      <i className={`mdi ${style.icon} me-2 font-size-18 lh-1`} />
      <div>
        {title && <h5 className="alert-heading font-size-14 mb-1">{title}</h5>}
        <p className="mb-0 font-size-13 df-pre-line">{message}</p>
        {showLink && (
          <Link to={linkHref} className="alert-link d-inline-block mt-1 font-size-13">
            {linkText}
          </Link>
        )}
      </div>
    </div>
  );
};

export default Alert;
