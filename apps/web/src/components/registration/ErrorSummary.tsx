import type { RefObject } from "react";
import { fieldId } from "./controls";
import type { ErrorItem } from "./form-state";

function fixCount(n: number) {
  return n === 1 ? "1 pole" : n < 5 ? `${n} polia` : `${n} polí`;
}

export function ErrorSummary({
  summaryRef,
  errors,
  serverError,
  onPick,
}: {
  summaryRef: RefObject<HTMLDivElement | null>;
  errors: ErrorItem[];
  serverError?: string;
  onPick: (key: string) => void;
}) {
  const show = errors.length > 0 || !!serverError;
  return (
    <div
      ref={summaryRef}
      tabIndex={-1}
      className={`summary ${show ? "" : "summary--empty"}`}
      aria-labelledby={show ? "summary-title" : undefined}
      role={show ? "alert" : undefined}
      data-focus-target=""
    >
      {show ? (
        <>
          <p id="summary-title" className="summary-title">
            <span aria-hidden="true">▲ </span>
            {serverError && errors.length === 0 ? serverError : `Ešte nie si pripravený – oprav ${fixCount(errors.length)}:`}
          </p>
          {errors.length > 0 ? (
            <ul className="summary-list">
              {errors.map((er) => (
                <li key={er.key}>
                  <a
                    href={`#${fieldId(er.key)}`}
                    onClick={(e) => {
                      e.preventDefault();
                      onPick(er.key);
                    }}
                  >
                    {er.where ? <span className="summary-where">{er.where}</span> : null}
                    {er.msg}
                  </a>
                </li>
              ))}
            </ul>
          ) : null}
        </>
      ) : null}
    </div>
  );
}
