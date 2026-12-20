import { useCallback, useEffect, useState, type FormEvent, type ReactNode } from "react";
import { browserSupportsWebAuthn, startRegistration } from "@simplewebauthn/browser";
import api, { apiErrorMessage } from "@/lib/api";
import { Modal } from "../components/ui/modal";
import { LoadingCard } from "./widgets";

/**
 * "My Profile → Security": password, authenticator-app two-factor
 * authentication and passkeys for the signed-in user (/api/auth/security).
 */
interface Security {
  hasPassword: boolean;
  twoFactor: { enabled: boolean; pending: boolean; confirmedAt: string | null; recoveryCodesLeft: number };
  passkeys: { _id: number; name: string; createdAt: string | null; lastUsedAt: string | null }[];
  settings: { methods: { password: boolean; otp: boolean; passkey: boolean }; defaultMethod: string; twoFactor: boolean };
}

type Dialog = null | "password" | "2fa-setup" | "2fa-disable" | "2fa-codes" | "passkey-add";
type Notice = { ok: boolean; text: string } | null;

function formatDate(value: string | null) {
  if (!value) return "Never";
  return new Intl.DateTimeFormat("en-IN", { dateStyle: "medium", timeStyle: "short" }).format(new Date(value));
}

export default function SecurityCard({ className = "" }: { className?: string }) {
  const [security, setSecurity] = useState<Security | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [dialog, setDialog] = useState<Dialog>(null);
  const [notice, setNotice] = useState<Notice>(null);
  const passkeySupported = typeof window !== "undefined" && browserSupportsWebAuthn();

  const load = useCallback(() => {
    api
      .get<Security>("/api/auth/security")
      .then((res) => setSecurity(res.data))
      .catch((err) => setError(apiErrorMessage(err, "Failed to load your security settings.")));
  }, []);

  useEffect(load, [load]);

  const close = (text?: string) => {
    setDialog(null);
    if (text) setNotice({ ok: true, text });
    load();
  };

  const removePasskey = async (id: number, name: string) => {
    if (!window.confirm(`Remove the passkey "${name}"? You won't be able to sign in with it any more.`)) return;
    try {
      const res = await api.delete(`/api/auth/security/passkeys/${id}`);
      setNotice({ ok: true, text: res.data.message });
      load();
    } catch (err) {
      setNotice({ ok: false, text: apiErrorMessage(err, "Failed to remove the passkey.") });
    }
  };

  if (error) return <div className="alert alert-danger">{error}</div>;
  if (!security) return <LoadingCard />;

  const { settings, twoFactor } = security;

  return (
    <div className={`card ${className}`} id="security">
      <div className="card-body">
        <h4 className="card-title mb-1">Security</h4>
        <p className="card-title-desc">How you sign in, and the extra protection on your account.</p>

        {notice && (
          <div className={`alert ${notice.ok ? "alert-success" : "alert-danger"} alert-dismissible font-size-13`} role="alert">
            {notice.text}
            <button type="button" className="btn-close" aria-label="Close" onClick={() => setNotice(null)} />
          </div>
        )}

        <ul className="list-group list-group-flush">
          {/* Password */}
          <SecurityRow
            icon="bx-lock-alt"
            tone="primary"
            title="Password"
            badge={security.hasPassword ? ["Set", "success"] : ["Not set", "warning"]}
            text={
              settings.methods.password
                ? security.hasPassword
                  ? "You can sign in with your email and password."
                  : "Set a password to sign in without waiting for an email code."
                : "Password sign-in is currently turned off by the administrator."
            }
            action={
              <button type="button" className="btn btn-soft-primary btn-sm" onClick={() => setDialog("password")}>
                {security.hasPassword ? "Change password" : "Set password"}
              </button>
            }
          />

          {/* Two-factor authentication */}
          <SecurityRow
            icon="bx-shield-quarter"
            tone="success"
            title="Two-factor authentication"
            badge={twoFactor.enabled ? ["On", "success"] : ["Off", "secondary"]}
            text={
              !settings.twoFactor
                ? "Two-factor authentication is turned off by the administrator."
                : twoFactor.enabled
                  ? `After your password or email code, we ask for a code from your authenticator app. ${twoFactor.recoveryCodesLeft} recovery code(s) left.`
                  : "Add a second step at sign-in with an authenticator app such as Google Authenticator, Microsoft Authenticator or Authy."
            }
            action={
              settings.twoFactor &&
              (twoFactor.enabled ? (
                <div className="d-flex flex-wrap gap-2 justify-content-end">
                  <button type="button" className="btn btn-light btn-sm" onClick={() => setDialog("2fa-codes")}>
                    Recovery codes
                  </button>
                  <button type="button" className="btn btn-soft-danger btn-sm" onClick={() => setDialog("2fa-disable")}>
                    Turn off
                  </button>
                </div>
              ) : (
                <button type="button" className="btn btn-soft-success btn-sm" onClick={() => setDialog("2fa-setup")}>
                  Set up
                </button>
              ))
            }
          />

          {/* Passkeys */}
          <SecurityRow
            icon="bx-fingerprint"
            tone="info"
            title="Passkeys"
            badge={security.passkeys.length ? [`${security.passkeys.length}`, "info"] : ["None", "secondary"]}
            text={
              !settings.methods.passkey
                ? "Passkey sign-in is turned off by the administrator."
                : !passkeySupported
                  ? "This browser does not support passkeys."
                  : "Sign in with your fingerprint, face or device PIN instead of a password. Works on phones, laptops and security keys."
            }
            action={
              settings.methods.passkey &&
              passkeySupported && (
                <button type="button" className="btn btn-soft-info btn-sm" onClick={() => setDialog("passkey-add")}>
                  <i className="bx bx-plus me-1" />
                  Add passkey
                </button>
              )
            }
          >
            {security.passkeys.length > 0 && (
              <div className="table-responsive mt-3">
                <table className="table table-sm align-middle table-nowrap mb-0">
                  <thead className="table-light">
                    <tr>
                      <th>Name</th>
                      <th>Added</th>
                      <th>Last used</th>
                      <th className="text-end">Action</th>
                    </tr>
                  </thead>
                  <tbody>
                    {security.passkeys.map((p) => (
                      <tr key={p._id}>
                        <td>
                          <i className="bx bx-key text-info me-1" />
                          {p.name}
                        </td>
                        <td>{formatDate(p.createdAt)}</td>
                        <td>{formatDate(p.lastUsedAt)}</td>
                        <td className="text-end">
                          <button type="button" className="btn btn-sm btn-soft-danger" title="Remove" onClick={() => removePasskey(p._id, p.name)}>
                            <i className="bx bx-trash" />
                          </button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </SecurityRow>
        </ul>
      </div>

      {dialog === "password" && <PasswordModal hasPassword={security.hasPassword} onClose={close} />}
      {dialog === "2fa-setup" && <TwoFactorSetupModal onClose={close} />}
      {dialog === "2fa-disable" && <TwoFactorCodeModal mode="disable" onClose={close} />}
      {dialog === "2fa-codes" && <TwoFactorCodeModal mode="codes" onClose={close} />}
      {dialog === "passkey-add" && <AddPasskeyModal onClose={close} />}
    </div>
  );
}

function SecurityRow(props: {
  icon: string;
  tone: string;
  title: string;
  badge: [string, string];
  text: string;
  action?: ReactNode;
  children?: ReactNode;
}) {
  return (
    <li className="list-group-item px-0 py-3">
      <div className="d-flex flex-wrap flex-sm-nowrap align-items-start align-items-sm-center gap-3">
        <div className="avatar-sm flex-shrink-0">
          <span className={`avatar-title rounded-circle bg-${props.tone}-subtle text-${props.tone} font-size-20`}>
            <i className={`bx ${props.icon}`} />
          </span>
        </div>
        <div className="df-security-text">
          <h5 className="font-size-14 mb-1">
            {props.title}
            <span className={`badge bg-${props.badge[1]}-subtle text-${props.badge[1]} ms-2`}>{props.badge[0]}</span>
          </h5>
          <p className="text-muted mb-0">{props.text}</p>
        </div>
        {props.action && <div className="flex-shrink-0 df-security-action">{props.action}</div>}
      </div>
      {props.children}
    </li>
  );
}

function NoticeAlert({ notice }: { notice: Notice }) {
  if (!notice) return null;
  return <div className={`alert ${notice.ok ? "alert-success" : "alert-danger"} font-size-13`}>{notice.text}</div>;
}

function CodeInput({ value, onChange, allowRecovery = false }: { value: string; onChange: (v: string) => void; allowRecovery?: boolean }) {
  return (
    <input
      className={`form-control ${allowRecovery ? "" : "df-otp-input"}`}
      inputMode={allowRecovery ? "text" : "numeric"}
      autoComplete="one-time-code"
      maxLength={allowRecovery ? 32 : 6}
      placeholder={allowRecovery ? "123456 or xxxxx-xxxxx" : "••••••"}
      value={value}
      onChange={(e) => onChange(allowRecovery ? e.target.value : e.target.value.replace(/\D/g, "").slice(0, 6))}
      autoFocus
    />
  );
}

function RecoveryCodes({ codes }: { codes: string[] }) {
  const copy = () => navigator.clipboard?.writeText(codes.join("\n"));
  const download = () => {
    const url = URL.createObjectURL(new Blob([`DholpurFresh recovery codes\n\n${codes.join("\n")}\n`], { type: "text/plain" }));
    const a = document.createElement("a");
    a.href = url;
    a.download = "dholpurfresh-recovery-codes.txt";
    a.click();
    URL.revokeObjectURL(url);
  };
  return (
    <>
      <div className="alert alert-warning font-size-13">
        <i className="mdi mdi-alert-outline me-1" />
        Save these recovery codes somewhere safe. Each one works once if you lose your phone. They won't be shown again.
      </div>
      <div className="bg-light rounded p-3 mb-3">
        <div className="row g-2 font-monospace font-size-14 text-center">
          {codes.map((c) => (
            <div className="col-6" key={c}>
              {c}
            </div>
          ))}
        </div>
      </div>
      <div className="d-flex gap-2">
        <button type="button" className="btn btn-light btn-sm" onClick={copy}>
          <i className="bx bx-copy me-1" />
          Copy
        </button>
        <button type="button" className="btn btn-light btn-sm" onClick={download}>
          <i className="bx bx-download me-1" />
          Download
        </button>
      </div>
    </>
  );
}

/** Set or change the password with a code emailed to the account. */
function PasswordModal({ hasPassword, onClose }: { hasPassword: boolean; onClose: (text?: string) => void }) {
  const [step, setStep] = useState<"request" | "verify">("request");
  const [otp, setOtp] = useState("");
  const [password, setPassword] = useState("");
  const [confirm, setConfirm] = useState("");
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState<Notice>(null);

  const sendOtp = async () => {
    setBusy(true);
    setNotice(null);
    try {
      const res = await api.post("/api/auth/send-set-password-otp");
      setNotice({ ok: true, text: res.data.message || "Code sent to your registered email." });
      setStep("verify");
    } catch (err) {
      setNotice({ ok: false, text: apiErrorMessage(err, "Failed to send the code.") });
    } finally {
      setBusy(false);
    }
  };

  const save = async (e: FormEvent) => {
    e.preventDefault();
    if (password.length < 8 || !/[a-z]/i.test(password) || !/\d/.test(password)) {
      return setNotice({ ok: false, text: "Use at least 8 characters with letters and numbers." });
    }
    if (password !== confirm) return setNotice({ ok: false, text: "The passwords do not match." });
    setBusy(true);
    setNotice(null);
    try {
      await api.post("/api/auth/set-or-update-password", { passwordOtp: otp, newPassword: password });
      onClose(hasPassword ? "Password changed." : "Password set. You can now sign in with it.");
    } catch (err) {
      setNotice({ ok: false, text: apiErrorMessage(err, "Failed to update the password.") });
    } finally {
      setBusy(false);
    }
  };

  return (
    <Modal isOpen onClose={() => onClose()} title={hasPassword ? "Change password" : "Set password"}>
      <NoticeAlert notice={notice} />
      {step === "request" ? (
        <>
          <p className="text-muted">We'll email a one-time code to your registered address. Use it to confirm the new password.</p>
          <div className="text-end">
            <button type="button" className="btn btn-light me-2" onClick={() => onClose()}>
              Cancel
            </button>
            <button type="button" className="btn btn-primary" onClick={sendOtp} disabled={busy}>
              {busy ? <span className="spinner-border spinner-border-sm" /> : "Send code"}
            </button>
          </div>
        </>
      ) : (
        <form onSubmit={save}>
          <div className="mb-3">
            <label className="form-label" htmlFor="pwd-otp">
              Code from your email
            </label>
            <input
              id="pwd-otp"
              className="form-control df-otp-input"
              inputMode="numeric"
              maxLength={6}
              value={otp}
              onChange={(e) => setOtp(e.target.value.replace(/\D/g, "").slice(0, 6))}
              required
            />
          </div>
          <div className="mb-3">
            <label className="form-label" htmlFor="pwd-new">
              New password
            </label>
            <input id="pwd-new" type="password" className="form-control" autoComplete="new-password" value={password} onChange={(e) => setPassword(e.target.value)} required />
            <div className="form-text">At least 8 characters, with letters and numbers.</div>
          </div>
          <div className="mb-3">
            <label className="form-label" htmlFor="pwd-confirm">
              Confirm password
            </label>
            <input id="pwd-confirm" type="password" className="form-control" autoComplete="new-password" value={confirm} onChange={(e) => setConfirm(e.target.value)} required />
          </div>
          <div className="d-flex justify-content-between align-items-center">
            <button type="button" className="btn btn-link p-0" onClick={sendOtp} disabled={busy}>
              Resend code
            </button>
            <button type="submit" className="btn btn-primary" disabled={busy || otp.length !== 6}>
              {busy ? <span className="spinner-border spinner-border-sm" /> : "Save password"}
            </button>
          </div>
        </form>
      )}
    </Modal>
  );
}

/** Scan the QR code, confirm with a code, then show the recovery codes. */
function TwoFactorSetupModal({ onClose }: { onClose: (text?: string) => void }) {
  const [setup, setSetup] = useState<{ secret: string; qrCode: string } | null>(null);
  const [code, setCode] = useState("");
  const [codes, setCodes] = useState<string[] | null>(null);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState<Notice>(null);

  useEffect(() => {
    api
      .post("/api/auth/security/two-factor")
      .then((res) => setSetup(res.data))
      .catch((err) => setNotice({ ok: false, text: apiErrorMessage(err, "Failed to start the setup.") }));
  }, []);

  const confirm = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setNotice(null);
    try {
      const res = await api.post("/api/auth/security/two-factor/confirm", { code });
      setCodes(res.data.recoveryCodes);
    } catch (err) {
      setNotice({ ok: false, text: apiErrorMessage(err, "Invalid code.") });
    } finally {
      setBusy(false);
    }
  };

  // Closing before confirming leaves 2FA off; the unconfirmed secret is discarded.
  const cancel = () => {
    if (!codes) api.delete("/api/auth/security/two-factor").catch(() => undefined);
    onClose(codes ? "Two-factor authentication is on." : undefined);
  };

  return (
    <Modal
      isOpen
      onClose={cancel}
      title="Set up two-factor authentication"
      footer={
        codes && (
          <button type="button" className="btn btn-primary" onClick={() => onClose("Two-factor authentication is on.")}>
            I've saved my codes
          </button>
        )
      }
    >
      <NoticeAlert notice={notice} />
      {codes ? (
        <RecoveryCodes codes={codes} />
      ) : !setup ? (
        !notice && (
          <div className="text-center py-4">
            <span className="spinner-border text-primary" />
          </div>
        )
      ) : (
        <form onSubmit={confirm}>
          <ol className="ps-3 text-muted">
            <li className="mb-2">Install an authenticator app (Google Authenticator, Microsoft Authenticator, Authy…).</li>
            <li className="mb-2">Scan this QR code with the app.</li>
            <li>Enter the 6-digit code the app shows.</li>
          </ol>
          <div className="text-center my-3">
            <img src={setup.qrCode} alt="Two-factor QR code" className="img-thumbnail df-qr" />
          </div>
          <p className="text-center text-muted font-size-12 mb-3">
            Can't scan? Enter this key: <code className="user-select-all">{setup.secret}</code>
          </p>
          <div className="mb-3">
            <label className="form-label">Code from the app</label>
            <CodeInput value={code} onChange={setCode} />
          </div>
          <div className="d-grid">
            <button type="submit" className="btn btn-success" disabled={busy || code.length !== 6}>
              {busy ? <span className="spinner-border spinner-border-sm" /> : "Turn on"}
            </button>
          </div>
        </form>
      )}
    </Modal>
  );
}

/** Turn 2FA off, or show new recovery codes — both need a current code. */
function TwoFactorCodeModal({ mode, onClose }: { mode: "disable" | "codes"; onClose: (text?: string) => void }) {
  const [code, setCode] = useState("");
  const [codes, setCodes] = useState<string[] | null>(null);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState<Notice>(null);

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setNotice(null);
    try {
      if (mode === "disable") {
        const res = await api.delete("/api/auth/security/two-factor", { data: { code } });
        onClose(res.data.message);
      } else {
        const res = await api.post("/api/auth/security/two-factor/recovery-codes", { code });
        setCodes(res.data.recoveryCodes);
      }
    } catch (err) {
      setNotice({ ok: false, text: apiErrorMessage(err, "Invalid authentication code.") });
    } finally {
      setBusy(false);
    }
  };

  return (
    <Modal
      isOpen
      onClose={() => onClose(codes ? "New recovery codes generated." : undefined)}
      title={mode === "disable" ? "Turn off two-factor authentication" : "New recovery codes"}
      footer={
        codes && (
          <button type="button" className="btn btn-primary" onClick={() => onClose("New recovery codes generated.")}>
            I've saved my codes
          </button>
        )
      }
    >
      <NoticeAlert notice={notice} />
      {codes ? (
        <RecoveryCodes codes={codes} />
      ) : (
        <form onSubmit={submit}>
          <p className="text-muted">
            {mode === "disable"
              ? "Enter a code from your authenticator app (or a recovery code) to confirm it's you."
              : "Your old recovery codes will stop working. Enter a code from your authenticator app to continue."}
          </p>
          <div className="mb-3">
            <CodeInput value={code} onChange={setCode} allowRecovery />
          </div>
          <div className="text-end">
            <button type="button" className="btn btn-light me-2" onClick={() => onClose()}>
              Cancel
            </button>
            <button type="submit" className={`btn ${mode === "disable" ? "btn-danger" : "btn-primary"}`} disabled={busy || !code.trim()}>
              {busy ? <span className="spinner-border spinner-border-sm" /> : mode === "disable" ? "Turn off" : "Generate codes"}
            </button>
          </div>
        </form>
      )}
    </Modal>
  );
}

/** Name the passkey, then let the browser create it. */
function AddPasskeyModal({ onClose }: { onClose: (text?: string) => void }) {
  const [name, setName] = useState(() => guessDeviceName());
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState<Notice>(null);

  const add = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setNotice(null);
    try {
      const { data } = await api.post("/api/auth/security/passkeys/options");
      let credential;
      try {
        credential = await startRegistration({ optionsJSON: data.options });
      } catch (err) {
        const already = err instanceof Error && err.name === "InvalidStateError";
        setNotice({ ok: false, text: already ? "This device already has a passkey for your account." : "Passkey creation was cancelled or timed out." });
        return;
      }
      await api.post("/api/auth/security/passkeys", { challengeId: data.challengeId, credential, name: name.trim() });
      onClose("Passkey added. You can now use it to sign in.");
    } catch (err) {
      setNotice({ ok: false, text: apiErrorMessage(err, "Failed to add the passkey.") });
    } finally {
      setBusy(false);
    }
  };

  return (
    <Modal isOpen onClose={() => onClose()} title="Add a passkey">
      <NoticeAlert notice={notice} />
      <form onSubmit={add}>
        <p className="text-muted">Your browser will ask you to confirm with your fingerprint, face, device PIN or a security key.</p>
        <div className="mb-3">
          <label className="form-label" htmlFor="passkey-name">
            Name
          </label>
          <input id="passkey-name" className="form-control" maxLength={60} value={name} onChange={(e) => setName(e.target.value)} placeholder="e.g. Office laptop" required />
        </div>
        <div className="text-end">
          <button type="button" className="btn btn-light me-2" onClick={() => onClose()}>
            Cancel
          </button>
          <button type="submit" className="btn btn-info" disabled={busy || !name.trim()}>
            {busy ? <span className="spinner-border spinner-border-sm" /> : "Create passkey"}
          </button>
        </div>
      </form>
    </Modal>
  );
}

function guessDeviceName(): string {
  const ua = navigator.userAgent;
  const os = /Android/i.test(ua) ? "Android" : /iPhone|iPad/i.test(ua) ? "iPhone" : /Mac/i.test(ua) ? "Mac" : /Windows/i.test(ua) ? "Windows" : /Linux/i.test(ua) ? "Linux" : "Device";
  const browser = /Edg\//.test(ua) ? "Edge" : /Chrome\//.test(ua) ? "Chrome" : /Firefox\//.test(ua) ? "Firefox" : /Safari\//.test(ua) ? "Safari" : "";
  return browser ? `${os} · ${browser}` : os;
}
