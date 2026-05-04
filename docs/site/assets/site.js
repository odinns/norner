const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

const drawThreadField = () => {
  const canvas = document.querySelector('[data-thread-field]');

  if (!(canvas instanceof HTMLCanvasElement)) {
    return;
  }

  const context = canvas.getContext('2d');

  if (context === null) {
    return;
  }

  const colors = ['#276f86', '#7b4f19', '#b84a35'];
  const shapes = ['square', 'triangle', 'round'];
  const strandCount = 30;
  const strands = Array.from({ length: strandCount }, (_, strand) => ({
      color: colors[strand % colors.length],
      phase: Math.random() * Math.PI * 2,
      shape: shapes[strand % shapes.length],
      speed: 0.32 + Math.random() * 0.46,
      strand,
      weave: 20 + Math.random() * 42,
      x: (strand + 0.5) / strandCount,
      size: 2 + Math.random() * 2.2,
    }));

  let width = 0;
  let height = 0;
  let documentHeight = 0;
  let animationFrame = 0;

  const resize = () => {
    const ratio = Math.min(window.devicePixelRatio || 1, 2);

    width = document.documentElement.scrollWidth;
    documentHeight = Math.max(
      document.body.scrollHeight,
      document.documentElement.scrollHeight,
      document.body.offsetHeight,
      document.documentElement.offsetHeight,
    );
    height = documentHeight;
    canvas.style.height = `${documentHeight}px`;
    canvas.width = Math.max(1, Math.floor(width * ratio));
    canvas.height = Math.max(1, Math.floor(height * ratio));
    context.setTransform(ratio, 0, 0, ratio, 0, 0);
  };

  const draw = (time) => {
    context.clearRect(0, 0, width, height);

    strands.forEach((strand) => {
      const spacing = 10 + (strand.strand % 4) * 2;
      const drift = (time * 0.024 * strand.speed) % spacing;

      for (let y = -spacing + drift; y < height + spacing; y += spacing) {
        const baseX = strand.x * width;
        const threadOffset = Math.sin(y * 0.011 + time * 0.00032 + strand.phase) * strand.weave;
        const braidOffset = Math.sin(time * 0.00026 + strand.strand * 0.7) * 18;
        const x = baseX + threadOffset + braidOffset;
        const fadeTop = Math.min(1, Math.max(0, y / 220));
        const fadeBottom = Math.min(1, Math.max(0, (height - y) / 420));
        const alpha = (0.16 + (strand.strand % 5) * 0.025) * fadeTop * fadeBottom;
        const size = strand.size;

        context.globalAlpha = alpha;
        context.fillStyle = strand.color;

        if (strand.shape === 'round') {
          context.beginPath();
          context.arc(x + size / 2, y + size / 2, size / 2, 0, Math.PI * 2);
          context.fill();
        } else if (strand.shape === 'triangle') {
          context.beginPath();
          context.moveTo(x + size / 2, y);
          context.lineTo(x + size, y + size);
          context.lineTo(x, y + size);
          context.closePath();
          context.fill();
        } else {
          context.fillRect(x, y, size, size);
        }
      }
    });

    context.globalAlpha = 1;
    animationFrame = window.requestAnimationFrame(draw);
  };

  resize();
  window.addEventListener('resize', resize, { passive: true });
  animationFrame = window.requestAnimationFrame(draw);

  return () => {
    window.cancelAnimationFrame(animationFrame);
    window.removeEventListener('resize', resize);
  };
};

if (!prefersReducedMotion.matches) {
  const revealItems = document.querySelectorAll('[data-reveal]');

  const observer = new IntersectionObserver(
    (entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          observer.unobserve(entry.target);
        }
      });
    },
    { rootMargin: '0px 0px -8% 0px' },
  );

  revealItems.forEach((item, index) => {
    item.style.setProperty('--reveal-delay', `${Math.min(index * 45, 220)}ms`);
    observer.observe(item);
  });

  drawThreadField();
} else {
  document.querySelectorAll('[data-reveal]').forEach((item) => {
    item.classList.add('is-visible');
  });
}
