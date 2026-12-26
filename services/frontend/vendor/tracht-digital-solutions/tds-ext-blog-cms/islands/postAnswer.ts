/**
 * The answer blocks of an article (2026-12-15): a short answer, the shop
 * service that fits and a short FAQ. The limits mirror `Domain\PostAnswer`
 * on the API, which refuses anything outside them with a 422.
 */
export const SHORT_ANSWER_MAX = 400;
export const FAQ_MAX = 6;
export const QUESTION_MAX = 200;
export const ANSWER_MAX = 1000;
const PRODUCT_SLUG = /^[a-z0-9](?:[a-z0-9-]{0,98}[a-z0-9])?$/;

export interface FaqItem {
  question: string;
  answer: string;
}

export interface PostAnswer {
  short_answer: string;
  related_product: string;
  faq: FaqItem[];
}

/** The FAQ as the API reads it: trimmed, blank pairs left out. */
export function cleanFaq(faq: FaqItem[]): FaqItem[] {
  return faq
    .map((f) => ({ question: f.question.trim(), answer: f.answer.trim() }))
    .filter((f) => f.question !== "" || f.answer !== "");
}

/** What keeps the answer blocks from saving, in the panel's words; null when they can be saved. */
export function answerProblem(a: PostAnswer): string | null {
  if (a.short_answer.trim().length > SHORT_ANSWER_MAX) {
    return `Die Kurzantwort hat mehr als ${SHORT_ANSWER_MAX} Zeichen.`;
  }
  const slug = a.related_product.trim();
  if (slug !== "" && !PRODUCT_SLUG.test(slug)) {
    return "Passende Leistung: bitte die Kurzadresse (Slug) der Shop-Leistung eintragen, z. B. website-check.";
  }
  const faq = cleanFaq(a.faq);
  if (faq.length > FAQ_MAX) return `Höchstens ${FAQ_MAX} Fragen.`;
  if (faq.some((f) => f.question === "" || f.answer === "")) return "Jede Frage braucht eine Antwort.";
  return null;
}

/** The answer blocks of a loaded post; anything malformed reads as empty. */
export function answerFromPost(d: Record<string, unknown>): PostAnswer {
  const faq = Array.isArray(d.faq)
    ? d.faq.flatMap((f) =>
        f && typeof f === "object" && typeof (f as FaqItem).question === "string" && typeof (f as FaqItem).answer === "string"
          ? [{ question: (f as FaqItem).question, answer: (f as FaqItem).answer }]
          : [],
      )
    : [];
  return {
    short_answer: typeof d.short_answer === "string" ? d.short_answer : "",
    related_product: typeof d.related_product === "string" ? d.related_product : "",
    faq,
  };
}
