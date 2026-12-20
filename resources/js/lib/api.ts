import axios, { AxiosHeaders } from "axios";

/**
 * Single entry point for talking to the Laravel API.
 *
 * - Base URL comes from VITE_API_URL (empty = same origin as the page).
 * - The Sanctum token for the area being viewed (/admin, /sub-admin,
 *   /supervisor) is attached as a Bearer token.
 * - 401 clears that token and sends the user to the area's sign in page;
 *   423 (maintenance) sends them to the maintenance page.
 */

export const API_ORIGIN = (import.meta.env.VITE_API_URL ?? "").replace(/\/+$/, "");

type Area = "admin" | "sub-admin" | "supervisor";

export const TOKEN_KEYS: Record<Area, string> = {
  admin: "admin-token",
  "sub-admin": "sub-admin-token",
  supervisor: "supervisor-token",
};

const SIGN_IN_PATHS: Record<Area, string> = {
  admin: "/admin/signin",
  "sub-admin": "/sub-admin/signin",
  supervisor: "/supervisor/signin",
};

export function currentArea(pathname = window.location.pathname): Area | null {
  if (pathname.startsWith("/sub-admin")) return "sub-admin";
  if (pathname.startsWith("/supervisor")) return "supervisor";
  if (pathname.startsWith("/admin")) return "admin";
  return null;
}

export function getToken(area: Area | null = currentArea()): string | null {
  if (area) return localStorage.getItem(TOKEN_KEYS[area]);
  // Pages outside an area (e.g. shared guards) use whichever token exists.
  return (
    localStorage.getItem(TOKEN_KEYS["sub-admin"]) ??
    localStorage.getItem(TOKEN_KEYS.admin) ??
    localStorage.getItem(TOKEN_KEYS.supervisor)
  );
}

export function setToken(area: Area, token: string) {
  localStorage.setItem(TOKEN_KEYS[area], token);
}

export function clearToken(area: Area | null = currentArea()) {
  if (area) localStorage.removeItem(TOKEN_KEYS[area]);
}

function bearer(value: string | null | undefined): string | undefined {
  if (!value) return undefined;
  return value.startsWith("Bearer ") ? value : `Bearer ${value}`;
}

/** Accepts "/api/x", "/x" or a full URL and returns an absolute API URL. */
export function apiUrl(path: string): string {
  if (/^https?:\/\//.test(path)) return path;
  const clean = path.startsWith("/api/") || path === "/api" ? path : `/api${path.startsWith("/") ? "" : "/"}${path}`;
  return `${API_ORIGIN}${clean}`;
}

/** Admin area: the Sub Admin whose data the /api/sub-admin screens work on ("" = all). */
const ACTING_KEY = "acting-sub-admin";
const ACTING_HEADER = "X-Sub-Admin-Id";

export function getActingSubAdmin(): string {
  return sessionStorage.getItem(ACTING_KEY) ?? "";
}

export function setActingSubAdmin(id: string) {
  if (id) sessionStorage.setItem(ACTING_KEY, id);
  else sessionStorage.removeItem(ACTING_KEY);
}

/** A header given by the caller wins; "" means no particular Sub Admin. */
function actingHeader(url: string, given: string | null | undefined): string {
  if (currentArea() !== "admin" || !/\/api\/sub-admin\//.test(url)) return "";
  return given ?? getActingSubAdmin();
}

let redirecting = false;

function handleStatus(status: number) {
  const area = currentArea();
  const onSignIn = /\/signin$/.test(window.location.pathname);
  if (status === 401 && area && !onSignIn && !redirecting) {
    redirecting = true;
    clearToken(area);
    window.location.assign(SIGN_IN_PATHS[area]);
  }
  if (status === 423 && window.location.pathname !== "/maintenance" && !redirecting) {
    redirecting = true;
    window.location.assign("/maintenance");
  }
}

const api = axios.create({ headers: { Accept: "application/json" } });

api.interceptors.request.use((config) => {
  config.url = apiUrl(config.url ?? "");
  const headers = AxiosHeaders.from(config.headers);
  const auth = bearer((headers.get("Authorization") as string | undefined) ?? getToken());
  if (auth) headers.set("Authorization", auth);
  else headers.delete("Authorization");
  const acting = actingHeader(config.url, headers.get(ACTING_HEADER) as string | undefined);
  if (acting) headers.set(ACTING_HEADER, acting);
  else headers.delete(ACTING_HEADER);
  config.headers = headers;
  return config;
});

api.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error?.response?.status) handleStatus(error.response.status);
    return Promise.reject(error);
  },
);

/**
 * fetch() with the same base URL, auth and status handling as `api`, for
 * screens that use the Fetch API directly.
 */
export async function apiFetch(path: string, init: RequestInit = {}): Promise<Response> {
  const headers = new Headers(init.headers);
  headers.set("Accept", "application/json");
  const auth = bearer(headers.get("Authorization") ?? getToken());
  if (auth) headers.set("Authorization", auth);
  else headers.delete("Authorization");
  const acting = actingHeader(apiUrl(path), headers.get(ACTING_HEADER));
  if (acting) headers.set(ACTING_HEADER, acting);
  else headers.delete(ACTING_HEADER);

  const response = await fetch(apiUrl(path), { ...init, headers });
  if (response.status === 401 || response.status === 423) handleStatus(response.status);
  return response;
}

/** First readable error message from an API error response. */
export function apiErrorMessage(error: unknown, fallback = "Something went wrong. Please try again."): string {
  if (axios.isAxiosError(error)) {
    const data = error.response?.data as { message?: string; error?: string } | undefined;
    if (data?.message || data?.error) return (data.message || data.error) as string;
    if (!error.response) return "Unable to reach the server. Check your connection.";
  }
  return fallback;
}

export default api;
