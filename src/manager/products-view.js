import { __ } from '@wordpress/i18n';
import { useMemo, useState } from '@wordpress/element';
import { Button } from '@wordpress/components';

import { plus } from '@wordpress/icons';

import DocsList from './list';

/**
 * The products as ordinary rows. A click on a row opens the product's panel.
 */
export default function ProductsView({
  tree,
  actions,
  focus,
  onFocusDone,
  onOpen,
  onAdd,
  onMove,
  onDragChange,
}) {
  const [selection, setSelection] = useState([]);
  const rows = useMemo(
    () => tree.products.map((p) => ({ ...p, kind: 'product', parent: 0, level: 0 })),
    [tree]
  );

  return (
    <div className="docspress-manager-page">
      <div className="docspress-manager-page__header">
        <div className="docspress-manager-page__title">
          <h2>{__('Products', '@@text_domain')}</h2>
        </div>
        <div className="docspress-manager-page__actions">
          <Button
            __next40pxDefaultSize
            variant="primary"
            icon={plus}
            onClick={() => onAdd({ kind: 'product' })}
          >
            {__('New product', '@@text_domain')}
          </Button>
        </div>
      </div>
      <p className="docspress-manager-page__note">
        {__(
          'Each product has its own docs home and sidebar. Open one to manage its collections and articles.',
          '@@text_domain'
        )}
      </p>
      <DocsList
        rows={rows}
        actions={actions}
        hrefFor={() => ''}
        onOpen={(row) => {
          onOpen(row.id);
          return true;
        }}
        canDrag={(row) => !!row.caps.edit}
        dropFor={(moving, target, after) =>
          moving.kind === 'product'
            ? {
                parent: 0,
                [after ? 'after' : 'before']: target.id,
                mark: after ? 'after' : 'before',
              }
            : null
        }
        onMove={onMove}
        onDragChange={onDragChange}
        focus={focus}
        onFocusDone={onFocusDone}
        selection={selection}
        onChangeSelection={setSelection}
        searchLabel={__('Search products', '@@text_domain')}
      />
    </div>
  );
}
