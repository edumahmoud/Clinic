"use client";

import { Minus, Plus, Target } from "lucide-react";
import { useEffect, useRef, useState } from "react";

/**
 * A place on a map, picked by clicking it.
 *
 * The console sets the branch pin and nowhere else does, so the pin has to be placeable by
 * someone who does not know what a latitude is. This draws the map the way every other map
 * draws it - OpenStreetMap's own tiles, Web Mercator, no API key and no map library - and
 * turns a click into the two numbers the API stores. Pasting the numbers still works for
 * anyone who has them from elsewhere, which is why the caller keeps its two inputs.
 */

const TILE = 256;
/** Cairo, the centre's own city, for a branch that has no pin yet. */
const FALLBACK = { lat: 30.0444, lon: 31.2357 };

const worldSize = (zoom: number): number => TILE * 2 ** zoom;

const project = (lat: number, lon: number, zoom: number): { x: number; y: number } => {
  const size = worldSize(zoom);
  const clamped = Math.max(-85.05112878, Math.min(85.05112878, lat));
  const radians = (clamped * Math.PI) / 180;

  return {
    x: ((lon + 180) / 360) * size,
    y: ((1 - Math.log(Math.tan(radians) + 1 / Math.cos(radians)) / Math.PI) / 2) * size,
  };
};

const unproject = (x: number, y: number, zoom: number): { lat: number; lon: number } => {
  const size = worldSize(zoom);
  const n = Math.PI - (2 * Math.PI * y) / size;

  return {
    lat: (180 / Math.PI) * Math.atan(0.5 * (Math.exp(n) - Math.exp(-n))),
    lon: (x / size) * 360 - 180,
  };
};

export function MapPin({
  latitude,
  longitude,
  onChange,
  height = 220,
}: {
  latitude: number | null;
  longitude: number | null;
  onChange: (latitude: number, longitude: number) => void;
  height?: number;
}) {
  const box = useRef<HTMLDivElement>(null);
  const [size, setSize] = useState({ width: 0, height });
  const [zoom, setZoom] = useState(14);
  const [centre, setCentre] = useState({ lat: latitude ?? FALLBACK.lat, lon: longitude ?? FALLBACK.lon });

  useEffect(() => {
    const element = box.current;

    if (element === null) return;

    const read = (): void => setSize({ width: element.clientWidth, height: element.clientHeight });
    const observer = new ResizeObserver(read);

    read();
    observer.observe(element);

    return () => observer.disconnect();
  }, []);

  // A pin set from the inputs (or from the API) moves the map to it.
  useEffect(() => {
    if (latitude === null || longitude === null) return;

    setCentre({ lat: latitude, lon: longitude });
  }, [latitude, longitude]);

  const middle = project(centre.lat, centre.lon, zoom);
  const left = middle.x - size.width / 2;
  const top = middle.y - size.height / 2;

  const tiles: { key: string; src: string; x: number; y: number }[] = [];

  if (size.width > 0 && size.height > 0) {
    const firstX = Math.floor(left / TILE);
    const lastX = Math.floor((left + size.width) / TILE);
    const firstY = Math.floor(top / TILE);
    const lastY = Math.floor((top + size.height) / TILE);
    const count = 2 ** zoom;

    for (let x = firstX; x <= lastX; x += 1) {
      for (let y = firstY; y <= lastY; y += 1) {
        if (y < 0 || y >= count) continue;

        // The world repeats east and west, so a branch near the antimeridian still draws.
        const wrapped = ((x % count) + count) % count;

        tiles.push({
          key: `${zoom}-${x}-${y}`,
          src: `https://tile.openstreetmap.org/${zoom}/${wrapped}/${y}.png`,
          x: x * TILE - left,
          y: y * TILE - top,
        });
      }
    }
  }

  const pin =
    latitude === null || longitude === null
      ? null
      : (() => {
          const point = project(latitude, longitude, zoom);

          return { x: point.x - left, y: point.y - top };
        })();

  return (
    <div>
      <div
        ref={box}
        className="relative w-full cursor-crosshair overflow-hidden rounded-xl border border-[var(--line)] bg-[var(--line-soft)]"
        style={{ height }}
        onClick={(event) => {
          const bounds = event.currentTarget.getBoundingClientRect();
          const point = unproject(left + (event.clientX - bounds.left), top + (event.clientY - bounds.top), zoom);

          onChange(Number(point.lat.toFixed(6)), Number(point.lon.toFixed(6)));
        }}
        role="presentation"
      >
        {tiles.map((tile) => (
          // eslint-disable-next-line @next/next/no-img-element -- a map tile is not a layout image
          <img
            key={tile.key}
            src={tile.src}
            alt=""
            draggable={false}
            className="pointer-events-none absolute select-none"
            style={{ left: tile.x, top: tile.y, width: TILE, height: TILE }}
          />
        ))}

        {pin === null ? (
          <span className="pointer-events-none absolute inset-x-10 top-2 rounded-md bg-white/90 px-2 py-1 text-center text-[12px] font-semibold text-[var(--muted-strong)]">
            اضغط على الخريطة لوضع دبوس الفرع
          </span>
        ) : (
          <span
            className="pointer-events-none absolute -translate-x-1/2 -translate-y-full"
            style={{ left: pin.x, top: pin.y }}
          >
            <svg width="26" height="34" viewBox="0 0 26 34" aria-hidden="true">
              <path d="M13 33C13 33 25 20.6 25 13A12 12 0 1 0 1 13c0 7.6 12 20 12 20Z" fill="#101815" stroke="#ffffff" strokeWidth="1.5" />
              <circle cx="13" cy="13" r="4.4" fill="#ffffff" />
            </svg>
          </span>
        )}

        <div className="absolute end-2 top-2 flex flex-col gap-1">
          <button
            type="button"
            aria-label="تكبير"
            onClick={(event) => {
              event.stopPropagation();
              setZoom((value) => Math.min(18, value + 1));
            }}
            className="grid size-7 place-items-center rounded-lg border border-[var(--line)] bg-[var(--surface)] text-[var(--ink-soft)] hover:bg-[var(--wash)]"
          >
            <Plus size={13} />
          </button>
          <button
            type="button"
            aria-label="تصغير"
            onClick={(event) => {
              event.stopPropagation();
              setZoom((value) => Math.max(4, value - 1));
            }}
            className="grid size-7 place-items-center rounded-lg border border-[var(--line)] bg-[var(--surface)] text-[var(--ink-soft)] hover:bg-[var(--wash)]"
          >
            <Minus size={13} />
          </button>
          <button
            type="button"
            aria-label="اذهب إلى الدبوس"
            onClick={(event) => {
              event.stopPropagation();

              if (latitude === null || longitude === null) return;

              setCentre({ lat: latitude, lon: longitude });
            }}
            className="grid size-7 place-items-center rounded-lg border border-[var(--line)] bg-[var(--surface)] text-[var(--ink-soft)] hover:bg-[var(--wash)]"
          >
            <Target size={13} />
          </button>
        </div>

        <a
          href="https://www.openstreetmap.org/copyright"
          target="_blank"
          rel="noreferrer"
          onClick={(event) => event.stopPropagation()}
          className="absolute bottom-1 start-1 rounded bg-white/85 px-1 text-[12px] text-[var(--muted)] hover:underline"
        >
          © OpenStreetMap
        </a>
      </div>
    </div>
  );
}
