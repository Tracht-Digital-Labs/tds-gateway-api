import { describe, expect, it } from "vitest";
import { answerFromPost, answerProblem, cleanFaq } from "./postAnswer";

const empty = { short_answer: "", related_product: "", faq: [] };

describe("the answer blocks hold the API's limits (2026-12-15)", () => {
  it("saves when everything is empty", () => {
    expect(answerProblem(empty)).toBeNull();
  });

  it("refuses a short answer over 400 characters", () => {
    expect(answerProblem({ ...empty, short_answer: "a".repeat(400) })).toBeNull();
    expect(answerProblem({ ...empty, short_answer: "a".repeat(401) })).toMatch(/400/);
  });

  it("takes only a shop slug as the fitting service", () => {
    expect(answerProblem({ ...empty, related_product: "website-check" })).toBeNull();
    expect(answerProblem({ ...empty, related_product: "https://shop.example/x" })).toMatch(/Slug/);
  });

  it("drops blank pairs and refuses a question without an answer or a seventh question", () => {
    expect(cleanFaq([{ question: " ", answer: "" }, { question: " F? ", answer: " A. " }])).toEqual([{ question: "F?", answer: "A." }]);
    expect(answerProblem({ ...empty, faq: [{ question: "F?", answer: "" }] })).toMatch(/Antwort/);
    expect(answerProblem({ ...empty, faq: Array(7).fill({ question: "F?", answer: "A." }) })).toMatch(/6/);
  });

  it("reads a loaded post and ignores malformed FAQ entries", () => {
    expect(answerFromPost({ short_answer: "Kurz.", related_product: null, faq: [{ question: "F?", answer: "A." }, { question: 1 }] })).toEqual({
      short_answer: "Kurz.",
      related_product: "",
      faq: [{ question: "F?", answer: "A." }],
    });
  });
});
