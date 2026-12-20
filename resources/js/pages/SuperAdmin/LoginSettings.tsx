import { useEffect, useState } from "react";
import api, { apiErrorMessage } from "@/lib/api";
import PageMeta from "../../components/common/PageMeta";
import PageBreadcrumb from "../../components/common/PageBreadCrumb";
import { Switch } from "@/skote/form";
import { ErrorAlert, LoadingCard } from "@/skote/widgets";

type Method = "password" | "otp";

interface Settings {
  methods: { password: boolean; otp: boolean; passkey: boolean };
  defaultMethod: Method;
  twoFactor: boolean;
}

const METHODS: { key: "password" | "otp" | "passkey"; title: string; text: string; icon: string; tone: string }[] = [
  {
    key: "password",
    title: "Password",
    text: "Email and password. Users without a password can set one with “Forgot password?” or from My Profile.",
    icon: "bx-lock-alt",
    tone: "primary",
  },
  {
    key: "otp",
    title: "Email OTP",
    text: "A one-time code sent to the user's email. The vendor/supervisor mobile app always uses email OTP.",
    icon: "bx-envelope",
    tone: "warning",
  },
  {
    key: "passkey",
    title: "Passkeys",
    text: "Fingerprint, face or device PIN (WebAuthn). Users add passkeys from My Profile → Security.",
    icon: "bx-fingerprint",
    tone: "info",
  },
];

/** Super Admin: which sign-in methods the web panels offer and the default one. */
export default function LoginSettings() {
  const [settings, setSettings] = useState<Settings | null>(null);
  const [saved, setSaved] = useState<Settings | null>(null);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [notice, setNotice] = useState<{ ok: boolean; text: string } | null>(null);

  useEffect(() => {
    api
      .get("/api/super-admin/login-settings")
      .then((res) => {
        setSettings(res.data.settings);
        setSaved(res.data.settings);
      })
      .catch((err) => setLoadError(apiErrorMessage(err, "Failed to load the login settings.")));
  }, []);

  if (loadError) return <ErrorAlert message={loadError} />;
  if (!settings) return <LoadingCard />;

  const toggleMethod = (key: keyof Settings["methods"], on: boolean) => {
    const methods = { ...settings.methods, [key]: on };
    // Keep the default on an enabled method.
    let defaultMethod = settings.defaultMethod;
    if (!methods[defaultMethod]) defaultMethod = methods.password ? "password" : "otp";
    setSettings({ ...settings, methods, defaultMethod });
    setNotice(null);
  };

  const noPrimary = !settings.methods.password && !settings.methods.otp;
  const dirty = JSON.stringify(settings) !== JSON.stringify(saved);

  const save = async () => {
    setSaving(true);
    setNotice(null);
    try {
      const res = await api.put("/api/super-admin/login-settings", {
        passwordEnabled: settings.methods.password,
        otpEnabled: settings.methods.otp,
        passkeyEnabled: settings.methods.passkey,
        twoFactorEnabled: settings.twoFactor,
        defaultMethod: settings.defaultMethod,
      });
      setSettings(res.data.settings);
      setSaved(res.data.settings);
      setNotice({ ok: true, text: res.data.message });
    } catch (err) {
      setNotice({ ok: false, text: apiErrorMessage(err, "Failed to save the login settings.") });
    } finally {
      setSaving(false);
    }
  };

  return (
    <>
      <PageMeta title="Login & Security | DholpurFresh" description="Sign-in methods for the DholpurFresh panels" />
      <PageBreadcrumb pageTitle="Login & Security" />

      <div className="row">
        <div className="col-xl-8">
          <div className="card">
            <div className="card-body">
              <h4 className="card-title mb-1">Sign-in methods</h4>
              <p className="card-title-desc">Applies to the Admin, Sub Admin and Supervisor panels. Users can sign in with any enabled method.</p>

              <ul className="list-group list-group-flush">
                {METHODS.map((m) => (
                  <li className="list-group-item px-0 py-3" key={m.key}>
                    <div className="d-flex align-items-center">
                      <div className="avatar-sm flex-shrink-0 me-3">
                        <span className={`avatar-title rounded-circle bg-${m.tone}-subtle text-${m.tone} font-size-20`}>
                          <i className={`bx ${m.icon}`} />
                        </span>
                      </div>
                      <div className="flex-grow-1 df-min-w-0">
                        <h5 className="font-size-14 mb-1">
                          {m.title}
                          {m.key !== "passkey" && settings.defaultMethod === m.key && settings.methods[m.key] && (
                            <span className="badge bg-primary ms-2">Default</span>
                          )}
                        </h5>
                        <p className="text-muted mb-0">{m.text}</p>
                      </div>
                      <div className="flex-shrink-0 ms-3">
                        <Switch id={`method-${m.key}`} tone="success" onLabel="On" offLabel="Off" checked={settings.methods[m.key]} onChange={(on) => toggleMethod(m.key, on)} />
                      </div>
                    </div>
                  </li>
                ))}
              </ul>

              {noPrimary && (
                <div className="alert alert-danger mt-3 mb-0">
                  <i className="mdi mdi-alert-circle-outline me-1" />
                  Keep password or email OTP enabled, otherwise nobody can sign in (passkeys are added after signing in).
                </div>
              )}
            </div>
          </div>

          <div className="card">
            <div className="card-body">
              <h4 className="card-title mb-1">Default method</h4>
              <p className="card-title-desc">Shown first on the sign-in screen. The other enabled method is one click away.</p>
              <div className="row g-3">
                {(["password", "otp"] as Method[]).map((key) => {
                  const enabled = settings.methods[key];
                  const active = settings.defaultMethod === key;
                  return (
                    <div className="col-sm-6" key={key}>
                      <label className={`card border mb-0 h-100 df-choice ${active ? "border-primary" : ""} ${enabled ? "" : "opacity-50"}`} htmlFor={`default-${key}`}>
                        <div className="card-body d-flex align-items-center">
                          <input
                            className="form-check-input me-3 mt-0"
                            type="radio"
                            name="default-method"
                            id={`default-${key}`}
                            checked={active}
                            disabled={!enabled}
                            onChange={() => setSettings({ ...settings, defaultMethod: key })}
                          />
                          <div>
                            <h5 className="font-size-14 mb-1">{key === "password" ? "Password" : "Email OTP"}</h5>
                            <p className="text-muted mb-0 font-size-13">{enabled ? (key === "password" ? "Email + password form first" : "“Send OTP” form first") : "Enable it above to choose it"}</p>
                          </div>
                        </div>
                      </label>
                    </div>
                  );
                })}
              </div>
            </div>
          </div>

          <div className="card">
            <div className="card-body">
              <div className="d-flex align-items-center">
                <div className="avatar-sm flex-shrink-0 me-3">
                  <span className="avatar-title rounded-circle bg-success-subtle text-success font-size-20">
                    <i className="bx bx-shield-quarter" />
                  </span>
                </div>
                <div className="flex-grow-1">
                  <h4 className="card-title mb-1">Two-factor authentication</h4>
                  <p className="text-muted mb-0">
                    Lets users add an authenticator app in My Profile. When on, accounts that set it up are asked for a code after the password or email OTP.
                    When off, the code is not asked and nobody can set it up; existing setups are kept for when it's turned back on.
                  </p>
                </div>
                <div className="flex-shrink-0 ms-3">
                  <Switch id="two-factor" tone="success" onLabel="On" offLabel="Off" checked={settings.twoFactor} onChange={(on) => setSettings({ ...settings, twoFactor: on })} />
                </div>
              </div>
            </div>
          </div>

          {notice && <div className={`alert ${notice.ok ? "alert-success" : "alert-danger"}`}>{notice.text}</div>}

          <div className="d-flex justify-content-end gap-2 mb-4">
            <button type="button" className="btn btn-light" onClick={() => setSettings(saved)} disabled={!dirty || saving}>
              Reset
            </button>
            <button type="button" className="btn btn-primary w-md" onClick={save} disabled={!dirty || saving || noPrimary}>
              {saving ? <span className="spinner-border spinner-border-sm" /> : "Save settings"}
            </button>
          </div>
        </div>

        <div className="col-xl-4">
          <div className="card">
            <div className="card-body">
              <h4 className="card-title mb-3">What users see</h4>
              <ul className="list-unstyled mb-0">
                <SummaryItem on={settings.methods.password} text={settings.defaultMethod === "password" ? "Password form (default)" : "Password tab"} />
                <SummaryItem on={settings.methods.otp} text={settings.defaultMethod === "otp" ? "Email code form (default)" : "Email code tab"} />
                <SummaryItem on={settings.methods.passkey} text="“Sign in with a passkey” button" />
                <SummaryItem on={settings.twoFactor} text="Authenticator code step (accounts with 2FA)" />
              </ul>
            </div>
          </div>
          <div className="card">
            <div className="card-body">
              <h4 className="card-title mb-3">Notes</h4>
              <ul className="text-muted ps-3 mb-0">
                <li className="mb-2">Passkey sign-in skips the 2FA step: a passkey already proves the device and the person.</li>
                <li className="mb-2">Passkeys need HTTPS on the real domain (they work on localhost for testing).</li>
                <li>Every change here is recorded in History.</li>
              </ul>
            </div>
          </div>
        </div>
      </div>
    </>
  );
}

function SummaryItem({ on, text }: { on: boolean; text: string }) {
  return (
    <li className="d-flex align-items-center mb-2">
      <i className={`mdi ${on ? "mdi-check-circle text-success" : "mdi-close-circle text-danger"} font-size-16 me-2`} />
      <span className={on ? "" : "text-muted text-decoration-line-through"}>{text}</span>
    </li>
  );
}
