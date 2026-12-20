import { useEffect, useState, type FormEvent, type ReactNode } from "react";
import { Link, useNavigate } from "react-router";
import { browserSupportsWebAuthn, startAuthentication } from "@simplewebauthn/browser";
import api, { apiErrorMessage, setToken } from "@/lib/api";
import PageMeta from "../components/common/PageMeta";

type Area = "admin" | "sub-admin" | "supervisor";
type Method = "password" | "otp";
type Step = "credentials" | "otp-code" | "two-factor" | "forgot" | "reset";

interface SignInProps {
  area: Area;
  role: "Admin" | "SubAdmin" | "Supervisor";
  panelName: string;
  homePath: string;
}

interface LoginOptions {
  methods: { password: boolean; otp: boolean; passkey: boolean };
  defaultMethod: Method;
  twoFactor: boolean;
}

interface LoginResult {
  token?: string;
  twoFactorRequired?: boolean;
  challengeToken?: string;
  message?: string;
}

/** Panels shown in the "Sign in as" switch; each keeps its own sign-in page. */
const PANELS: { area: Area; label: string; icon: string }[] = [
  { area: "admin", label: "Admin", icon: "bx-shield-quarter" },
  { area: "sub-admin", label: "Sub Admin", icon: "bx-user-pin" },
];

const RESEND_SECONDS = 60;

/** An error whose message is shown as-is (not an API error). */
class NoticeError extends Error {}

/**
 * Skote sign-in card (Staterkit auth-login) for the web panels. Offers what
 * the Super Admin enabled in GET /api/auth/login-options: password (with
 * reset by emailed code), email OTP, passkey, then the authenticator-app step
 * when the account has two-factor authentication.
 */
export default function SignIn({ area, role, panelName, homePath }: SignInProps) {
  const navigate = useNavigate();
  const [options, setOptions] = useState<LoginOptions | null>(null);
  const [method, setMethod] = useState<Method>("password");
  const [step, setStep] = useState<Step>("credentials");
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [showPassword, setShowPassword] = useState(false);
  const [otp, setOtp] = useState("");
  const [code, setCode] = useState("");
  const [useRecovery, setUseRecovery] = useState(false);
  const [challengeToken, setChallengeToken] = useState("");
  const [newPassword, setNewPassword] = useState("");
  const [confirmPassword, setConfirmPassword] = useState("");
  const [loading, setLoading] = useState(false);
  const [resendIn, setResendIn] = useState(0);
  const [message, setMessage] = useState<{ ok: boolean; text: string } | null>(null);
  const passkeySupported = typeof window !== "undefined" && browserSupportsWebAuthn();

  useEffect(() => {
    api
      .get<LoginOptions>("/api/auth/login-options")
      .then((res) => {
        setOptions(res.data);
        setMethod(res.data.defaultMethod);
      })
      // If the options can't load, offer password and OTP; the API still enforces the settings.
      .catch(() => setOptions({ methods: { password: true, otp: true, passkey: false }, defaultMethod: "password", twoFactor: true }));
  }, []);

  useEffect(() => {
    if (resendIn <= 0) return;
    const timer = setTimeout(() => setResendIn((s) => s - 1), 1000);
    return () => clearTimeout(timer);
  }, [resendIn]);

  const run = async (action: () => Promise<void>, fallback: string) => {
    setLoading(true);
    setMessage(null);
    try {
      await action();
    } catch (err) {
      setMessage({ ok: false, text: err instanceof NoticeError ? err.message : apiErrorMessage(err, fallback) });
    } finally {
      setLoading(false);
    }
  };

  /** Token -> go to the panel; challenge -> ask for the authenticator code. */
  const handleResult = (data: LoginResult) => {
    if (data.twoFactorRequired && data.challengeToken) {
      setChallengeToken(data.challengeToken);
      setCode("");
      setUseRecovery(false);
      setStep("two-factor");
      setMessage({ ok: true, text: data.message || "Enter the code from your authenticator app." });
      return;
    }
    if (data.token) setToken(area, data.token);
    setMessage({ ok: true, text: "Signed in. Redirecting…" });
    navigate(homePath);
  };

  const requireEmail = () => {
    if (email.trim()) return true;
    setMessage({ ok: false, text: "Please enter your email address." });
    return false;
  };

  const signInWithPassword = (e: FormEvent) => {
    e.preventDefault();
    if (!requireEmail()) return;
    if (!password) return setMessage({ ok: false, text: "Please enter your password." });
    run(async () => {
      const res = await api.post<LoginResult>("/api/auth/signin-password", { email: email.trim(), password, role });
      handleResult(res.data);
    }, "Invalid email or password.");
  };

  const sendOtp = (e?: FormEvent) => {
    e?.preventDefault();
    if (!requireEmail()) return;
    run(async () => {
      const res = await api.post("/api/auth/signin", { email: email.trim(), role });
      setMessage({ ok: true, text: res.data.message || "OTP sent to your email." });
      setStep("otp-code");
      setResendIn(RESEND_SECONDS);
    }, "Failed to send OTP.");
  };

  const verifyOtp = (e: FormEvent) => {
    e.preventDefault();
    if (!/^\d{6}$/.test(otp)) return setMessage({ ok: false, text: "Enter the 6-digit code from your email." });
    run(async () => {
      const res = await api.post<LoginResult>("/api/auth/verify-account", { email: email.trim(), otp, role });
      handleResult(res.data);
    }, "Invalid credentials or OTP");
  };

  const signInWithPasskey = () =>
    run(async () => {
      const { data } = await api.post("/api/auth/passkey/options");
      let credential;
      try {
        credential = await startAuthentication({ optionsJSON: data.options });
      } catch {
        throw new NoticeError("Passkey sign-in was cancelled or timed out.");
      }
      const res = await api.post<LoginResult>("/api/auth/passkey/signin", { challengeId: data.challengeId, credential, role });
      handleResult(res.data);
    }, "Passkey sign-in failed.");

  const verifyTwoFactor = (e: FormEvent) => {
    e.preventDefault();
    if (!code.trim()) return setMessage({ ok: false, text: useRecovery ? "Enter one of your recovery codes." : "Enter the 6-digit code." });
    run(async () => {
      const res = await api.post<LoginResult>("/api/auth/two-factor-challenge", { challengeToken, code: code.trim() });
      handleResult(res.data);
    }, "Invalid authentication code.");
  };

  const sendResetCode = (e?: FormEvent) => {
    e?.preventDefault();
    if (!requireEmail()) return;
    run(async () => {
      const res = await api.post("/api/auth/forgot-password", { email: email.trim(), role });
      setMessage({ ok: true, text: res.data.message });
      setOtp("");
      setStep("reset");
      setResendIn(RESEND_SECONDS);
    }, "Failed to send the code.");
  };

  const resetPassword = (e: FormEvent) => {
    e.preventDefault();
    if (!/^\d{6}$/.test(otp)) return setMessage({ ok: false, text: "Enter the 6-digit code from your email." });
    if (newPassword !== confirmPassword) return setMessage({ ok: false, text: "The passwords do not match." });
    run(async () => {
      const res = await api.post("/api/auth/reset-password", {
        email: email.trim(),
        role,
        otp,
        password: newPassword,
        password_confirmation: confirmPassword,
      });
      setPassword("");
      setNewPassword("");
      setConfirmPassword("");
      setOtp("");
      setMethod("password");
      setStep("credentials");
      setMessage({ ok: true, text: res.data.message });
    }, "Failed to reset the password.");
  };

  const backToSignIn = () => {
    setStep("credentials");
    setOtp("");
    setCode("");
    setMessage(null);
  };

  const switchMethod = (next: Method) => {
    setMethod(next);
    setStep("credentials");
    setMessage(null);
  };

  const methods = options?.methods;
  const bothMethods = !!methods?.password && !!methods?.otp;
  const showPasskey = !!methods?.passkey && passkeySupported;

  const submit = (label: string) => (
    <div className="mt-4 d-grid">
      <button className="btn btn-primary" type="submit" disabled={loading}>
        {loading ? <span className="spinner-border spinner-border-sm" /> : label}
      </button>
    </div>
  );

  const emailField = (
    <div className="mb-3">
      <label htmlFor="email" className="form-label">
        Email
      </label>
      <input
        id="email"
        type="email"
        className="form-control"
        placeholder="you@example.com"
        autoComplete="username webauthn"
        value={email}
        onChange={(e) => setEmail(e.target.value)}
        autoFocus
      />
    </div>
  );

  const emailSummary = (onChange: () => void) => (
    <div className="mb-3">
      <label className="form-label d-flex justify-content-between">
        <span>Email</span>
        <button type="button" className="btn btn-link p-0 font-size-13" onClick={onChange}>
          Change
        </button>
      </label>
      <div className="form-control bg-light text-truncate">{email}</div>
    </div>
  );

  const codeInput = (id: string, label: string) => (
    <div className="mb-3">
      <label htmlFor={id} className="form-label">
        {label}
      </label>
      <input
        id={id}
        className="form-control df-otp-input"
        inputMode="numeric"
        autoComplete="one-time-code"
        maxLength={6}
        placeholder="••••••"
        value={otp}
        onChange={(e) => setOtp(e.target.value.replace(/\D/g, "").slice(0, 6))}
        autoFocus
      />
    </div>
  );

  const passwordInput = (id: string, value: string, onChange: (v: string) => void, autoComplete: string, placeholder = "Enter password") => (
    <div className="input-group auth-pass-inputgroup">
      <input
        id={id}
        type={showPassword ? "text" : "password"}
        className="form-control"
        placeholder={placeholder}
        autoComplete={autoComplete}
        value={value}
        onChange={(e) => onChange(e.target.value)}
      />
      <button className="btn btn-light" type="button" onClick={() => setShowPassword((v) => !v)} aria-label={showPassword ? "Hide password" : "Show password"}>
        <i className={`mdi ${showPassword ? "mdi-eye-off-outline" : "mdi-eye-outline"}`} />
      </button>
    </div>
  );

  const resendLink = (onResend: () => void): ReactNode => (
    <div className="mt-4 text-center font-size-13">
      {resendIn > 0 ? (
        <span className="text-muted">Resend code in {resendIn}s</span>
      ) : (
        <button type="button" className="btn btn-link p-0 font-size-13" onClick={onResend} disabled={loading}>
          Didn't get it? Resend code
        </button>
      )}
    </div>
  );

  let body: ReactNode;
  if (!options) {
    body = (
      <div className="text-center py-4">
        <span className="spinner-border text-primary" />
      </div>
    );
  } else if (step === "two-factor") {
    body = (
      <form onSubmit={verifyTwoFactor} noValidate>
        <div className="text-center mb-4">
          <div className="avatar-md mx-auto mb-3">
            <div className="avatar-title rounded-circle bg-light text-primary font-size-24">
              <i className="bx bx-shield-quarter" />
            </div>
          </div>
          <h5>Two-step verification</h5>
          <p className="text-muted mb-0">
            {useRecovery ? "Enter one of the recovery codes you saved." : "Open your authenticator app and enter the 6-digit code."}
          </p>
        </div>
        <div className="mb-3">
          <label htmlFor="tfa-code" className="form-label">
            {useRecovery ? "Recovery code" : "Authentication code"}
          </label>
          {useRecovery ? (
            <input id="tfa-code" className="form-control" autoComplete="off" placeholder="xxxxx-xxxxx" value={code} onChange={(e) => setCode(e.target.value)} autoFocus />
          ) : (
            <input
              id="tfa-code"
              className="form-control df-otp-input"
              inputMode="numeric"
              autoComplete="one-time-code"
              maxLength={6}
              placeholder="••••••"
              value={code}
              onChange={(e) => setCode(e.target.value.replace(/\D/g, "").slice(0, 6))}
              autoFocus
            />
          )}
        </div>
        {submit("Verify")}
        <div className="mt-4 text-center font-size-13">
          <button
            type="button"
            className="btn btn-link p-0 font-size-13"
            onClick={() => {
              setUseRecovery((v) => !v);
              setCode("");
            }}
          >
            {useRecovery ? "Use the authenticator app instead" : "Lost your phone? Use a recovery code"}
          </button>
          <span className="text-muted mx-2">·</span>
          <button type="button" className="btn btn-link p-0 font-size-13" onClick={backToSignIn}>
            Back to sign in
          </button>
        </div>
      </form>
    );
  } else if (step === "forgot") {
    body = (
      <form onSubmit={sendResetCode} noValidate>
        <div className="alert alert-info font-size-13" role="alert">
          Enter your email and we'll send you a code to set a new password.
        </div>
        {emailField}
        {submit("Send code")}
        <div className="mt-4 text-center font-size-13">
          <button type="button" className="btn btn-link p-0 font-size-13" onClick={backToSignIn}>
            <i className="mdi mdi-arrow-left me-1" />
            Back to sign in
          </button>
        </div>
      </form>
    );
  } else if (step === "reset") {
    body = (
      <form onSubmit={resetPassword} noValidate>
        {emailSummary(() => setStep("forgot"))}
        {codeInput("reset-code", "Code from your email")}
        <div className="mb-3">
          <label htmlFor="new-password" className="form-label">
            New password
          </label>
          {passwordInput("new-password", newPassword, setNewPassword, "new-password", "At least 8 characters, letters and numbers")}
        </div>
        <div className="mb-3">
          <label htmlFor="confirm-password" className="form-label">
            Confirm new password
          </label>
          <input
            id="confirm-password"
            type={showPassword ? "text" : "password"}
            className="form-control"
            autoComplete="new-password"
            value={confirmPassword}
            onChange={(e) => setConfirmPassword(e.target.value)}
          />
        </div>
        {submit("Set new password")}
        {resendLink(() => sendResetCode())}
      </form>
    );
  } else if (step === "otp-code") {
    body = (
      <form onSubmit={verifyOtp} noValidate>
        {emailSummary(backToSignIn)}
        {codeInput("otp", "One-time code")}
        {submit("Verify & Log In")}
        {resendLink(() => sendOtp())}
      </form>
    );
  } else {
    body = (
      <>
        {bothMethods && (
          <ul className="nav nav-pills nav-justified bg-light rounded p-1 mb-4" role="tablist">
            {(["password", "otp"] as Method[]).map((m) => (
              <li className="nav-item" key={m}>
                <button type="button" role="tab" aria-selected={method === m} className={`nav-link w-100 ${method === m ? "active" : ""}`} onClick={() => switchMethod(m)}>
                  <i className={`bx ${m === "password" ? "bx-lock-alt" : "bx-envelope"} me-1`} />
                  {m === "password" ? "Password" : "Email code"}
                </button>
              </li>
            ))}
          </ul>
        )}

        {method === "password" && methods?.password ? (
          <form onSubmit={signInWithPassword} noValidate>
            {emailField}
            <div className="mb-3">
              <div className="float-end">
                <button
                  type="button"
                  className="btn btn-link p-0 font-size-13 text-muted"
                  onClick={() => {
                    setStep("forgot");
                    setMessage(null);
                  }}
                >
                  Forgot password?
                </button>
              </div>
              <label htmlFor="password" className="form-label">
                Password
              </label>
              {passwordInput("password", password, setPassword, "current-password")}
            </div>
            {submit("Log In")}
          </form>
        ) : (
          <form onSubmit={sendOtp} noValidate>
            {emailField}
            {submit("Send OTP")}
            <p className="text-muted text-center font-size-13 mt-3 mb-0">
              <i className="mdi mdi-email-fast-outline me-1" />
              We'll email you a one-time code.
            </p>
          </form>
        )}

        {showPasskey && (
          <>
            <div className="df-auth-divider my-4">
              <span>or</span>
            </div>
            <div className="d-grid">
              <button type="button" className="btn btn-outline-primary" onClick={signInWithPasskey} disabled={loading}>
                <i className="bx bx-fingerprint me-1" />
                Sign in with a passkey
              </button>
            </div>
          </>
        )}
      </>
    );
  }

  return (
    <>
      <PageMeta title={`Sign in | ${panelName} | DholpurFresh`} description={`Sign in to the DholpurFresh ${panelName}`} />
      <div className="df-auth">
        <div className="container">
          <div className="row justify-content-center">
            <div className="col-md-8 col-lg-6 col-xl-5">
              <div className="card overflow-hidden">
                <div className="bg-primary-subtle">
                  <div className="row">
                    <div className="col-7">
                      <div className="text-primary p-4 pb-5">
                        <h5 className="text-primary">{step === "forgot" || step === "reset" ? "Reset password" : "Welcome Back !"}</h5>
                        <p className="mb-0">Sign in to the DholpurFresh {panelName}.</p>
                      </div>
                    </div>
                    <div className="col-5 align-self-end">
                      <img src="/skote/images/profile-img.png" alt="" className="img-fluid" />
                    </div>
                  </div>
                </div>
                <div className="card-body pt-0">
                  <div className="df-auth-logo">
                    <span className="df-auth-brand">
                      <i className="bx bx-droplet" />
                    </span>
                  </div>

                  <div className="p-2">
                    {step === "credentials" && (
                      <nav className="mb-4" aria-label="Sign in as">
                        <p className="text-muted text-center font-size-13 mb-1">Sign in as</p>
                        <ul className="nav nav-tabs nav-tabs-custom nav-justified">
                          {PANELS.map((p) => (
                            <li className="nav-item" key={p.area}>
                              <Link
                                to={`/${p.area}/signin`}
                                className={`nav-link text-nowrap px-1 ${p.area === area ? "active" : ""}`}
                                aria-current={p.area === area ? "page" : undefined}
                              >
                                <i className={`bx ${p.icon} me-1`} />
                                {p.label}
                              </Link>
                            </li>
                          ))}
                        </ul>
                      </nav>
                    )}
                    {message && (
                      <div className={`alert ${message.ok ? "alert-success" : "alert-danger"} font-size-13`} role="alert">
                        {message.text}
                      </div>
                    )}
                    {body}
                  </div>
                </div>
              </div>
              <div className="mt-4 text-center text-muted font-size-13">
                <p className="mb-0">© {new Date().getFullYear()} DholpurFresh · Bhole Baba Milk Food Industries</p>
              </div>
            </div>
          </div>
        </div>
      </div>
    </>
  );
}
