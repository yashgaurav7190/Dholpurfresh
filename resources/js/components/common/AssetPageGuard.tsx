import api, { currentArea } from "@/lib/api";
import { ReactNode, useEffect, useRef, useState } from "react";

const INACTIVITY_LIMIT = 10 * 60 * 1000;

interface AssetPageGuardProps {
  children: ReactNode;
}

export default function AssetPageGuard({ children }: AssetPageGuardProps) {
  const [isUnlocked, setIsUnlocked] = useState(false);
  const [password, setPassword] = useState("");
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(false);
  const lockTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

  const lockPage = () => {
    setIsUnlocked(false);
    setPassword("");
    setError("This page was locked after 10 minutes of inactivity.");
  };

  useEffect(() => {
    if (!isUnlocked) return;

    const resetLockTimer = () => {
      if (lockTimer.current) clearTimeout(lockTimer.current);
      lockTimer.current = setTimeout(lockPage, INACTIVITY_LIMIT);
    };
    const activityEvents = ["mousedown", "keydown", "scroll", "touchstart"];

    activityEvents.forEach((event) => window.addEventListener(event, resetLockTimer));
    resetLockTimer();

    return () => {
      activityEvents.forEach((event) => window.removeEventListener(event, resetLockTimer));
      if (lockTimer.current) clearTimeout(lockTimer.current);
    };
  }, [isUnlocked]);

  const handleUnlock = async (event: React.FormEvent) => {
    event.preventDefault();
    setLoading(true);
    setError("");

    try {
      await api.post(`/api/auth/verify-password`, { password });
      setIsUnlocked(true);
      setPassword("");
    } catch (err: any) {
      setError(err.response?.data?.message || "Invalid password.");
    } finally {
      setLoading(false);
    }
  };

  if (isUnlocked) return <>{children}</>;

  // Skote lock screen (Staterkit auth-lock-screen.html).
  return (
    <div className="row justify-content-center">
      <div className="col-md-8 col-lg-6 col-xl-5">
        <div className="card overflow-hidden">
          <div className="bg-primary-subtle">
            <div className="row">
              <div className="col-7">
                <div className="text-primary p-4">
                  <h5 className="text-primary">Lock screen</h5>
                  <p className="mb-0">Enter your password to unlock Manage Assets.</p>
                </div>
              </div>
              <div className="col-5 align-self-end">
                <img src="/skote/images/profile-img.png" alt="" className="img-fluid" />
              </div>
            </div>
          </div>
          <div className="card-body pt-0">
            <div className="df-auth-logo">
              <span className="df-auth-brand df-auth-brand-sm">
                <i className="bx bx-lock-alt" />
              </span>
            </div>
            <form className="p-2" onSubmit={handleUnlock}>
              {error && <div className="alert alert-danger font-size-13">{error}</div>}
              <div className="mb-3">
                <label className="form-label" htmlFor="unlock-password">
                  Password
                </label>
                <input
                  id="unlock-password"
                  type="password"
                  className="form-control"
                  value={password}
                  onChange={(event) => setPassword(event.target.value)}
                  placeholder="Enter password"
                  autoComplete="current-password"
                  required
                />
              </div>
              <div className="text-end">
                <button type="submit" className="btn btn-primary w-md" disabled={loading}>
                  {loading ? <span className="spinner-border spinner-border-sm" /> : "Unlock"}
                </button>
              </div>
              <p className="text-muted font-size-12 mt-4 mb-0">
                <i className="mdi mdi-information-outline me-1" />
                No password yet? Set one from <a href={currentArea() === "admin" ? "/admin/profile" : "/sub-admin/profile"}>My Profile</a>. The page locks again after 10 minutes of inactivity.
              </p>
            </form>
          </div>
        </div>
      </div>
    </div>
  );
}