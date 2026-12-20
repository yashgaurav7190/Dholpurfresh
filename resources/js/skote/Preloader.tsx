/** Skote preloader (Staterkit layouts-preloader.html). */
export default function Preloader() {
  return (
    <div id="preloader">
      <div id="status">
        <div className="spinner-chase">
          {Array.from({ length: 6 }, (_, i) => (
            <div key={i} className="chase-dot" />
          ))}
        </div>
      </div>
    </div>
  );
}
