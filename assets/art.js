// The same artwork as ui_art() in ui.php, so a name gives the same picture in PHP and in the browser.
window.hsArt = function (seed, cols, rows) {
  const C = { b: '#2b44f0', c: '#ff5f3d', s: '#ffc93c', m: '#2fc99a', p: '#ffb5dc', y: '#c9dbff', i: '#121a4b' };
  const PALETTES = ['bp pc sb cs', 'mi sm is ym', 'cp ic pi sc', 'yb bm mb iy', 'si bs cb yc', 'pb mp bs im'];
  const SHAPES = [
    'M0 0H100A100 100 0 0 1 0 100Z', 'M0 0A100 100 0 0 1 100 100A100 100 0 0 1 0 0Z', 'M0 0H100A100 100 0 0 1 0 100Z',
    'M0 0H100A50 50 0 0 1 0 0ZM0 50H100A50 50 0 0 1 0 50Z', 'M50 0A50 50 0 0 1 50 100A50 50 0 0 1 50 0Z', 'M0 0H100L0 100Z',
    'M0 0A100 100 0 0 1 100 100A100 100 0 0 1 0 0Z', 'M50 24A26 26 0 0 1 50 76A26 26 0 0 1 50 24Z'
  ];
  let h = 7;
  for (const byte of new TextEncoder().encode(seed.trim())) h = (Math.imul(h, 31) + byte) & 0x7fffffff;
  const next = n => { h = (Math.imul(h, 1103515245) + 12345) & 0x7fffffff; return (h >> 16) % n; };
  next(2);
  const pairs = PALETTES[next(6)].split(' ');
  let out = '', prev = -1;
  for (let y = 0; y < rows; y++) for (let x = 0; x < cols; x++) {
    let p = next(4);
    if (p === prev) p = (p + 1) % 4;
    prev = p;
    const shape = SHAPES[next(8)], turn = next(4) * 90;
    out += '<svg x="' + x * 100 + '" y="' + y * 100 + '" width="100.5" height="100.5"><rect width="101" height="101" fill="' + C[pairs[p][0]]
      + '"/><path class="t" style="--r:' + turn + 'deg;--d:' + ((x + y) % 2 ? -1 : 1) + '" fill="' + C[pairs[p][1]] + '" d="' + shape + '"/></svg>';
  }
  return '<svg class="art" viewBox="0 0 ' + cols * 100 + ' ' + rows * 100 + '" preserveAspectRatio="xMidYMid slice" aria-hidden="true">' + out + '</svg>';
};
