<template>
  <footer class="mt-16 border-t border-line">
    <div class="page-container flex flex-col gap-4 py-8 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <p class="font-display text-[18px] font-bold leading-none text-text">Klas<span class="text-primary">.</span></p>
        <p class="mt-2 text-[14px] text-muted">Buy a course once. Keep it and learn at your pace.</p>
      </div>
      <nav aria-label="Footer" class="flex flex-wrap items-center gap-x-6 gap-y-2 text-[14px]">
        <RouterLink to="/" class="text-text hover:text-primary">Courses</RouterLink>
        <RouterLink to="/learn" class="text-text hover:text-primary">My learning</RouterLink>
        <span class="text-muted">© 2026 Klas</span>
      </nav>
    </div>
  </footer>
</template>
