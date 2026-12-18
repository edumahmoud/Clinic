export default function Loading() {
  return (
    <main className="stack" aria-busy="true" aria-live="polite">
      <div className="skeleton" />
      <div className="skeleton" />
      <div className="skeleton" />
    </main>
  );
}
