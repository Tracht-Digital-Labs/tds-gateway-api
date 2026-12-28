import { useEffect, useState } from "react";
import { Alert, FormAlert, Spinner, toast } from "@tracht-digital-labs/tds-shared/components";
import { apiFetch, describeFailure, sendJson } from "@tracht-digital-labs/tds-shared/api";

type Texts = Record<string, string>;

interface AutoReply {
  texts: Texts;
  defaults: Texts;
  mailer_configured: boolean;
}

const REPLIES = [
  {
    toggle: "autoreply_on_new",
    text: "autoreply_text_new",
    label: "Neues Ticket bestätigen",
    hint: "Geht an den Absender, sobald aus seiner E-Mail ein Ticket geworden ist.",
  },
  {
    toggle: "autoreply_on_reply",
    text: "autoreply_text_reply",
    label: "Antwort auf ein Ticket bestätigen",
    hint: "Höchstens einmal am Tag je Ticket.",
  },
  {
    toggle: "autoreply_on_rejected",
    text: "autoreply_text_rejected",
    label: "Absender ohne Berechtigung informieren",
    hint: "Höchstens einmal je Woche und Adresse. Auch Spam bekommt dann eine Antwort, oft an eine erfundene Adresse.",
  },
] as const;

const SIGNATURE = "autoreply_signature";

/** The automatic replies to incoming support mail: which ones go out, and their wording. */
export default function AutoReplySettings() {
  const [toggles, setToggles] = useState<Record<string, boolean>>({});
  const [reply, setReply] = useState<AutoReply | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    void (async () => {
      const [texts, switches] = await Promise.all([
        apiFetch("/admin/tickets/autoreply").catch(() => null),
        apiFetch("/admin/ticket-settings").catch(() => null),
      ]);
      if (!texts?.ok || !switches?.ok) {
        setError(
          describeFailure(texts?.ok ? switches : texts, "Automatische Antworten konnten nicht geladen werden", {
            adminOnly: true,
          }),
        );
        return;
      }
      setToggles(((await switches.json()) as { settings: Record<string, boolean> }).settings);
      setReply((await texts.json()) as AutoReply);
    })();
  }, []);

  if (error) return <FormAlert message={error} />;
  if (reply === null) return <p><Spinner /></p>;

  const setText = (key: string, value: string) =>
    setReply({ ...reply, texts: { ...reply.texts, [key]: value } });

  const save = async () => {
    setBusy(true);
    const responses = await Promise.all([
      sendJson("/admin/ticket-settings", "PUT", Object.fromEntries(REPLIES.map((r) => [r.toggle, Boolean(toggles[r.toggle])]))).catch(() => null),
      sendJson("/admin/settings/support-tickets", "PUT", {
        // A text equal to its default is stored empty, so it follows the default.
        settings: Object.keys(reply.defaults).map((key) => {
          const text = (reply.texts[key] ?? "").trim();
          return { key, secret: false, value: text === reply.defaults[key] ? "" : text };
        }),
      }).catch(() => null),
    ]);
    setBusy(false);
    const failed = responses.find((res) => !res?.ok);
    if (failed !== undefined) {
      toast.danger(describeFailure(failed, "Speichern fehlgeschlagen"));
      return;
    }
    // An emptied text means the default again; show what will be sent.
    setReply({
      ...reply,
      texts: Object.fromEntries(
        Object.entries(reply.defaults).map(([key, fallback]) => [key, reply.texts[key]?.trim() || fallback]),
      ),
    });
    toast.success("Automatische Antworten gespeichert.");
  };

  return (
    <div className="tds-stack tds-stack--loose">
      {reply.mailer_configured ? null : (
        <Alert tone="warning">
          Es geht noch keine Antwort hinaus: Der E-Mail-Versand ist nicht eingerichtet.{" "}
          <a href="#settings-mail">E-Mail-Versand einrichten</a>
        </Alert>
      )}
      <p className="marginalia">
        Die Anrede mit dem Namen des Absenders steht immer davor. <code>{"{{ticket}}"}</code> wird zur Ticketnummer.
        Newsletter, Abwesenheitsnotizen und andere automatische E-Mails bekommen nie eine Antwort.
      </p>
      {REPLIES.map((item) => (
        <div key={item.toggle} className="tds-stack tds-stack--tight">
          <label className="tds-toggle-row">
            <span>{item.label}</span>
            <input
              type="checkbox"
              checked={Boolean(toggles[item.toggle])}
              onChange={(e) => setToggles({ ...toggles, [item.toggle]: e.target.checked })}
            />
          </label>
          <p className="marginalia">{item.hint}</p>
          {toggles[item.toggle] ? (
            <textarea
              className="field-boxed"
              rows={5}
              aria-label={`${item.label}: Text`}
              value={reply.texts[item.text] ?? ""}
              onChange={(e) => setText(item.text, e.target.value)}
            />
          ) : null}
        </div>
      ))}
      <label className="block">
        <span className="text-sm">Grußformel</span>
        <textarea
          className="field-boxed"
          rows={3}
          value={reply.texts[SIGNATURE] ?? ""}
          onChange={(e) => setText(SIGNATURE, e.target.value)}
        />
      </label>
      <div className="tds-toolbar">
        <button type="button" className="btn btn-primary" onClick={() => void save()} disabled={busy}>
          {busy ? <Spinner size="sm" /> : "Speichern"}
        </button>
        <span className="marginalia">Ein leerer Text stellt die Vorgabe wieder her.</span>
      </div>
    </div>
  );
}
