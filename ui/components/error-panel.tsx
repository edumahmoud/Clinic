'use client';

import { useRouter } from 'next/navigation';
import { useState } from 'react';
import type { Translate } from '@/lib/i18n';

/**
 * A failure that says it failed.
 *
 * A screen that could not read the API shows this and a retry - never an empty table
 * that reads as "nothing happened today".
 */
export function ErrorPanel({ t, forbidden = false }: { t: Translate; forbidden?: boolean }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);

  return (
    <div className="fail">
      <b>{forbidden ? t('common.forbiddenTitle') : t('common.errorTitle')}</b>
      <p>{forbidden ? t('common.forbiddenBody') : t('common.errorBody')}</p>
      {!forbidden && (
        <button
          className="btn"
          type="button"
          disabled={busy}
          onClick={() => {
            setBusy(true);
            router.refresh();
          }}
        >
          {busy ? t('common.loading') : t('common.retry')}
        </button>
      )}
    </div>
  );
}
