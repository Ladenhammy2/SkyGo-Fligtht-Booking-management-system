import { useState, type SyntheticEvent } from "react";
import { useLocation, useNavigate } from "react-router-dom";
import { ApiError } from "@/api/client";
import { useAuth } from "@/stores/auth";
import { Button, ErrorText, Field, Input } from "@/components/ui";

export default function LoginPage() {
  const { login, submitOtp } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const from = (location.state as { from?: string } | null)?.from ?? "/";

  const [step, setStep] = useState<"credentials" | "otp">("credentials");
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [code, setCode] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [fields, setFields] = useState<Record<string, string[]>>({});

  const onCredentials = async (e: SyntheticEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    setFields({});
    try {
      const result = await login(email, password);
      if (result.kind === "2fa") {
        setStep("otp");
      } else {
        void navigate(from, { replace: true });
      }
    } catch (err) {
      if (err instanceof ApiError) {
        setError(err.message);
        setFields(err.fields ?? {});
      } else {
        setError("Login failed. Please try again.");
      }
    } finally {
      setBusy(false);
    }
  };

  const onOtp = async (e: SyntheticEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await submitOtp(code);
      void navigate(from, { replace: true });
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Verification failed.");
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="flex min-h-screen items-center justify-center bg-[--color-navy-900] p-4">
      <div className="w-full max-w-sm rounded-[--radius-lg] bg-[--color-surface] p-6 shadow-xl">
        <div className="mb-6 text-center">
          <p className="text-2xl font-bold text-[--color-text]">
            Sky<span className="text-[--color-gold-500]">Go</span>
          </p>
          <p className="mt-1 text-sm text-[--color-text-muted]">Staff portal</p>
        </div>

        {step === "credentials" ? (
          <form onSubmit={onCredentials} className="space-y-4">
            <Field label="Email" error={fields.email?.[0]}>
              <Input
                type="email"
                required
                autoComplete="username"
                value={email}
                onChange={(e) => {
                  setEmail(e.target.value);
                }}
                autoFocus
              />
            </Field>
            <Field label="Password" error={fields.password?.[0]}>
              <Input
                type="password"
                required
                autoComplete="current-password"
                value={password}
                onChange={(e) => {
                  setPassword(e.target.value);
                }}
              />
            </Field>
            <ErrorText>{error}</ErrorText>
            <Button type="submit" disabled={busy} className="w-full">
              {busy ? "Signing in…" : "Sign in"}
            </Button>
          </form>
        ) : (
          <form onSubmit={onOtp} className="space-y-4">
            <p className="text-sm text-[--color-text-muted]">
              Enter the 6-digit code from your authenticator app, or a recovery code.
            </p>
            <Field label="Verification code">
              <Input
                inputMode="numeric"
                autoComplete="one-time-code"
                required
                value={code}
                onChange={(e) => {
                  setCode(e.target.value);
                }}
                autoFocus
                placeholder="000000"
              />
            </Field>
            <ErrorText>{error}</ErrorText>
            <Button type="submit" disabled={busy} className="w-full">
              {busy ? "Verifying…" : "Verify"}
            </Button>
            <Button
              variant="ghost"
              className="w-full"
              onClick={() => {
                setStep("credentials");
              }}
            >
              Back to sign in
            </Button>
          </form>
        )}
      </div>
    </div>
  );
}
