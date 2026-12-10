# Menu ও Dashboard Card Hover Zoom — বাংলা ব্যাখ্যা

## কী পরিবর্তন হয়েছে

Dashboard-এর sidebar menu link এবং Dashboard-এর card-এর ওপর mouse নিলে সেগুলো সামান্য বড় দেখায়। Mouse সরিয়ে নিলে আগের আকারে ফিরে আসে। Menu-এর রং, card-এর তথ্য, বা permission-ভিত্তিক দৃশ্যমানতার নিয়ম বদলায়নি।

## কোন ফাইলে পরিবর্তন

- `resources/views/dashboard/dashboard.blade.php` — `<style>` অংশে sidebar menu-র hover CSS যোগ করা হয়েছে।
- `resources/views/dashboard/dashboard-body.blade.php` — Dashboard card-এর transition এবং hover CSS যোগ করা হয়েছে।

## Menu-র কোড কীভাবে কাজ করে

```css
.sidebar-wrapper .metismenu a:hover {
    transform: scale(1.03);
}
```

1. `.sidebar-wrapper` sidebar-এর বাইরের container-কে চিহ্নিত করে।
2. `.metismenu a` sidebar-এর menu link-গুলোকে নির্বাচন করে। তাই প্রধান menu ও submenu—দুই ধরনের link-ই এর আওতায় আসে।
3. `:hover` কেবল mouse pointer link-এর ওপর থাকলে নিয়মটি প্রয়োগ করে।
4. `scale(1.03)` link-টিকে তার স্বাভাবিক আকারের ১.০৩ গুণ দেখায়—অর্থাৎ প্রায় ৩% বড় করে।
5. Link-এর স্বাভাবিক animation আগেই `public/assets/css/app.css`-এ `transition: all 0.3s ease-out;` দিয়ে নির্ধারিত আছে। তাই বড় হওয়া এবং আগের আকারে ফেরার পরিবর্তনটি মসৃণ হয়।

## Dashboard card-এর কোড কীভাবে কাজ করে

```css
.dashboard-metric-card {
    min-height: 190px;
    transition: transform 0.3s ease-out;
}

.dashboard-metric-card:hover {
    transform: scale(1.03);
}
```

1. `dashboard-metric-card` class-টি Dashboard-এর KPI, profit trend এবং summary card-এ আগে থেকেই ব্যবহার করা হয়েছে।
2. `min-height: 190px` আগের card layout অপরিবর্তিত রাখে।
3. `transition: transform 0.3s ease-out` transform পরিবর্তনটিকে ০.৩ সেকেন্ডে মসৃণ করে।
4. `:hover` mouse pointer card-এর ওপর থাকলেই নিয়মটি চালু করে।
5. `scale(1.03)` menu-র মতো card-টিকেও প্রায় ৩% বড় দেখায়।

দুটি CSS-ই Blade-এর `<style>` block-এ রাখা হয়েছে বলে আলাদা CSS build বা controller-এ পরিবর্তনের প্রয়োজন হয়নি। নতুন CSS rule-গুলোর ঠিক ওপরে থাকা বাংলা comment-গুলোও তাদের উদ্দেশ্য ব্যাখ্যা করে।

## কোনগুলো পরিবর্তন করা হয়নি

এই অনুরোধটি শুধু menu ও Dashboard card-এর চেহারা সম্পর্কিত, তাই controller, model, migration, test বা service-এ কোনো পরিবর্তন দরকার হয়নি। নতুন backend আচরণ বা database পরিবর্তনও যোগ করা হয়নি।

## কীভাবে যাচাই করবেন

1. Laravel অ্যাপ চালু করে Dashboard খুলুন।
2. Sidebar-এর একটি menu link-এর ওপর mouse রাখুন।
3. Link-টি অল্প বড় হচ্ছে কি না দেখুন; mouse সরালে আগের আকারে ফেরার কথা।
4. Submenu খোলা থাকলে সেখানকার link-এও একই আচরণ দেখুন।
5. KPI, Profit Trend অথবা summary card-এর ওপর mouse রেখে একই zoom effect নিশ্চিত করুন।
