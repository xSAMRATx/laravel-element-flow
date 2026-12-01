<template>
  <div class="cv-card">
    <button class="btn-save" @click="saveCv">Save CV</button>
  </div>
</template>

<script setup>
const saveCv = () => axios.post('/api/cvs')
</script>
