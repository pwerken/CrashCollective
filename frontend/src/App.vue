<script setup lang="ts">
const smokeEndpoint = '/api/v1/smoke';
</script>

<template>
  <main class="shell">
    <section class="hero">
      <p class="eyebrow">Elite Dangerous bookmark synchronization</p>
      <h1>CrashCollective</h1>
      <p>
        Manage and share exploration bookmarks with your fellow commanders.
        RhinoSpotter synchronization is the next implementation target.
      </p>
      <a :href="smokeEndpoint">View application smoke status</a>
    </section>
  </main>
</template>
