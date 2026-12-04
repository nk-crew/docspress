export function dismissOnBackdrop(dialog, close) {
  const outside = (e) => {
    const box = dialog.getBoundingClientRect();
    return (
      e.target === dialog &&
      (e.clientX < box.left ||
        e.clientX >= box.right ||
        e.clientY < box.top ||
        e.clientY >= box.bottom)
    );
  };
  let pressedOutside = false;
  dialog.addEventListener('pointerdown', (e) => {
    pressedOutside = outside(e);
  });
  dialog.addEventListener('click', (e) => {
    if (pressedOutside && outside(e)) {
      close();
    }
    pressedOutside = false;
  });
}
