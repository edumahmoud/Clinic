'use client';

export default function Error({ reset }: { error: Error; reset: () => void }) {
  return (
    <main className="stack">
      <p className="card error" role="alert">
        تعذّر تحميل البيانات. / The data could not be loaded.
      </p>
      <button className="button" type="button" onClick={reset}>
        إعادة المحاولة / Retry
      </button>
    </main>
  );
}
