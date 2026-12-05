import { useState, type SyntheticEvent } from "react";
import { Link, useParams } from "react-router-dom";
import { api, ApiError } from "@/api/client";
import { Button, ErrorText, Field, Input } from "@/components/ui";

/** Public page — converts a staff invite link into an active account. */
export default function InviteAcceptPage() {
  const { token = "" } = useParams();
  const [name, setName] = useState("");
  const [password, setPassword] = useState("");
  const [confirm, setConfirm] = useState("");
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [fields, setFields] = useState<Record<string, string[]>>({});

  const onSubmit = async (e: SyntheticEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    setFields({});
    try {
      await api.post("/staff-invites/accept", {
        token,
        name,
        password,
        password_confirmation: confirm,
      });
      setDone(true);
    } catch (err) {
      if (err instanceof ApiError) {
        setError(err.message);
        setFields(err.fields ?? {});
      } else {
        setError("Could not accept the invite.");
      }
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="flex min-h-screen items-center justify-center bg-[--color-navy-900] p-4">
      <div className="w-full max-w-sm rounded-[--radius-lg] bg-[--color-surface] p-6 shadow-xl">
        <p className="mb-1 text-2xl font-bold">
          Sky<span className="text-[--color-gold-500]">Go</span>
        </p>
        <p className="mb-6 text-sm text-[--color-text-muted]">Accept your staff invitation</p>

        {done ? (
          <div className="space-y-4">
            <p className="text-sm text-[--color-success]">
              Your account is ready. Sign in with your email and new password.
            </p>
            <Link to="/login">
              <Button className="w-full">Go to sign in</Button>
            </Link>
          </div>
        ) : (
          <form onSubmit={onSubmit} className="space-y-4">
            <Field label="Full name" error={fields.name?.[0]}>
              <Input
                required
                value={name}
                onChange={(e) => {
                  setName(e.target.value);
                }}
                autoFocus
              />
            </Field>
            <Field label="Password" error={fields.password?.[0]}>
              <Input
                type="password"
                required
                minLength={8}
                autoComplete="new-password"
                value={password}
                onChange={(e) => {
                  setPassword(e.target.value);
                }}
              />
            </Field>
            <Field label="Confirm password">
              <Input
                type="password"
                required
                autoComplete="new-password"
                value={confirm}
                onChange={(e) => {
                  setConfirm(e.target.value);
                }}
              />
            </Field>
            <ErrorText>{fields.token?.[0] ?? error}</ErrorText>
            <Button type="submit" disabled={busy || token === ""} className="w-full">
              {busy ? "Creating account…" : "Accept invite"}
            </Button>
          </form>
        )}
      </div>
    </div>
  );
}
