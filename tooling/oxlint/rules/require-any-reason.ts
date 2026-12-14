import { defineRule } from "@oxlint/plugins";

const DISABLE = /^\s*(?:oxlint|eslint)-disable(?:-next-line|-line)?(?![-\w])([\s\S]*)$/;
const REASON = /\s--\s+\S/;

export const requireAnyReasonRule = defineRule({
  meta: {
    type: "problem",
    docs: {
      description: "Require a reason on a directive that allows `any`.",
    },
    messages: {
      reason:
        "Say why `any` is needed: `oxlint-disable-next-line typescript/no-explicit-any -- <reason>`.",
    },
  },
  createOnce(context) {
    return {
      Program() {
        for (const comment of context.sourceCode.getAllComments()) {
          const directive = DISABLE.exec(comment.value);

          if (!directive) continue;

          const [rules = ""] = directive[1]!.split(/\s--\s/);
          const allowsAny = rules.trim() === "" || rules.includes("no-explicit-any");

          if (allowsAny && !REASON.test(comment.value)) {
            context.report({ node: comment, messageId: "reason" });
          }
        }
      },
    };
  },
});
