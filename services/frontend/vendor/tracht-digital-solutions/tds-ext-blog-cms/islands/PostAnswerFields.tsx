import { ANSWER_MAX, FAQ_MAX, QUESTION_MAX, SHORT_ANSWER_MAX, type FaqItem, type PostAnswer } from "./postAnswer";

interface Props {
  value: PostAnswer;
  onChange: (next: PostAnswer) => void;
}

/**
 * The editor's answer blocks: short answer, fitting shop service, FAQ.
 * All optional; each language of an article has its own.
 */
export function PostAnswerFields({ value, onChange }: Props) {
  const setFaq = (faq: FaqItem[]) => onChange({ ...value, faq });
  const setItem = (i: number, patch: Partial<FaqItem>) =>
    setFaq(value.faq.map((f, j) => (j === i ? { ...f, ...patch } : f)));

  return (
    <fieldset className="tds-stack">
      <legend>Antwort-Bausteine (optional)</legend>

      <label className="tds-field-row">
        Kurzantwort
        <textarea
          className="field-boxed"
          value={value.short_answer}
          onChange={(e) => onChange({ ...value, short_answer: e.target.value })}
          maxLength={SHORT_ANSWER_MAX}
          rows={3}
          placeholder="Zwei, drei Sätze, die die Leitfrage des Artikels direkt beantworten"
        />
        <span className="marginalia">{value.short_answer.length} / {SHORT_ANSWER_MAX} Zeichen</span>
      </label>

      <label className="tds-field-row">
        Passende Leistung (Slug im Shop)
        <input
          className="field-boxed"
          value={value.related_product}
          onChange={(e) => onChange({ ...value, related_product: e.target.value })}
          maxLength={100}
          placeholder="z. B. website-check"
        />
        <span className="marginalia">Erscheint nur, solange die Leistung im Shop veröffentlicht ist.</span>
      </label>

      <div className="tds-field-row">
        <span>Häufige Fragen ({value.faq.length} / {FAQ_MAX})</span>
        <ul className="tds-list">
          {value.faq.map((f, i) => (
            <li key={i} className="tds-list__row tds-stack tds-stack--tight">
              <label className="tds-field-row">
                Frage {i + 1}
                <input
                  className="field-boxed"
                  value={f.question}
                  onChange={(e) => setItem(i, { question: e.target.value })}
                  maxLength={QUESTION_MAX}
                />
              </label>
              <label className="tds-field-row">
                Antwort {i + 1}
                <textarea
                  className="field-boxed"
                  value={f.answer}
                  onChange={(e) => setItem(i, { answer: e.target.value })}
                  maxLength={ANSWER_MAX}
                  rows={2}
                />
              </label>
              <div className="tds-toolbar">
                <button type="button" className="btn btn-ghost" onClick={() => setFaq(value.faq.filter((_, j) => j !== i))}>
                  Frage {i + 1} entfernen
                </button>
              </div>
            </li>
          ))}
        </ul>
        {value.faq.length < FAQ_MAX ? (
          <div className="tds-toolbar">
            <button type="button" className="btn btn-ghost" onClick={() => setFaq([...value.faq, { question: "", answer: "" }])}>
              Frage hinzufügen
            </button>
          </div>
        ) : null}
      </div>
    </fieldset>
  );
}
