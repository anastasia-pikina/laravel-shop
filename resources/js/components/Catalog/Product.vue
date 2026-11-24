<template >
    <BreadCrumbs :items="breadItems" />
    <div class="container py-5" style="padding-top:70px;">
        <!-- TODO dont allow accessing of the route to this page '/info' except if there is info to display -->
        <div v-if="downloadStatus === 'notFound'" class="text-center py-5">
            <h1>404 — Товар не найден</h1>
            <router-link to="/products">Вернуться в каталог</router-link>
        </div>
        <div v-else-if="downloadStatus === 'error'" class="text-center py-5">
            <h1>Не удалось загрузить товар</h1>
            <button type="button" @click="fetchProduct(Number(route.params.id))">Попробовать снова</button>
        </div>
        <template v-else>
            <Box :item="item.details" :reviews="reviews" :isLoading="downloadStatus === 'isDownloading'" />
            <Text v-if="downloadStatus === 'isDownload'" :item="item.details" />

            <div v-if="downloadStatus === 'isDownload'" class="related-item">
                <hr>
                <h6 class="pb-4">RELATED PRODUCTS</h6>
                <Card :cards="sliceItems" />
            </div>
        </template>

    </div>
</template>

<script setup lang="ts">

import { useRoute } from 'vue-router';
import {reactive, computed, ref, watch} from 'vue';
import { Product } from '../types';
import BreadCrumbs from "../Layers/BreadCrumbs.vue";
import Box from "./Product/Box.vue";
import Text from "./Product/Text.vue";
import Card from "./Products/Card.vue";

import {useMainStore} from '../../store';
import axios from "axios";
const store = useMainStore()
const route = useRoute();

const downloadStatus = ref<'isDownloading' | 'isDownload' | 'notFound' | 'error'>('isDownloading');
let latestRequestId = 0;
interface Item {
    details: Product
    relatedItems: Product[],
}

const item: Item = reactive({
    details: {},
    relatedItems: []
});

const reviews = ref({
    count: 0,
    average_rating: 0,
});

const breadItems = ref([]);

const updateBreadcrumbs = () => {
    let items = [{ name: 'Каталог', link: '/products' }];
    let cat = item.details.category;
    if (cat) {
        let parentPath = '';
        if (cat.parent) {
            parentPath = cat.parent.code + '/';
            items.push({ name: cat.parent.name, link: '/products/' + parentPath });
        }
        items.push({ name: cat.name, link: '/products/' + parentPath + cat.code + '/' });
    }
    items.push({ name: item.details.name });
    breadItems.value = store.getBreadCrumbs(items);
};

const fetchProduct = async (id: number) => {
    const requestId = ++latestRequestId;
    breadItems.value = [];
    item.details = {};
    item.relatedItems = [];
    reviews.value.count = 0;
    reviews.value.average_rating = 0;
    downloadStatus.value = 'isDownloading';
    try {
        const response = await axios.get('/api/products/' + id);
        if (requestId !== latestRequestId) return;

        item.details = response.data.product;
        item.relatedItems = response.data.recommended || [];
        reviews.value.count = response.data.reviews_count;
        reviews.value.average_rating = response.data.reviews_average_rating;
        updateBreadcrumbs();
        downloadStatus.value = 'isDownload';
    } catch (error) {
        if (requestId !== latestRequestId) return;
        downloadStatus.value = axios.isAxiosError(error) && error.response?.status === 404
            ? 'notFound'
            : 'error';
    }
};

watch(() => route.params.id, (newId) => {
    if (newId) fetchProduct(Number(newId));
}, { immediate: true });

const sliceItems = computed(() => item.relatedItems)
</script>

<style scoped>
hr {
    width: 50px;
    border-bottom: 1px solid black;
}

.related-item {
    padding-left: 8rem;
    padding-right: 8rem;
    height: auto;
    text-align: center;
}
</style>
