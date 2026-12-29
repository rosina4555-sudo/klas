<script setup>
import StatusMessage from '../components/StatusMessage.vue'
</script>

<template>
  <div class="page-container py-16">
    <StatusMessage title="This page does not exist." message="Check the address, or start again from the course list.">
      <RouterLink :to="{ name: 'home' }" class="btn btn-primary">Browse courses</RouterLink>
    </StatusMessage>
  </div>
</template>
