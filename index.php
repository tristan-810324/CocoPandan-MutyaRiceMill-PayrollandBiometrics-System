<!DOCTYPE html>
<html lang="fil" class="scroll-smooth">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description"
        content="Mutya Rice Mill offers premium, authentic Coco Pandan rice straight from San Isidro, Nueva Ecija. Experience pure, fresh grains milled with precision.">
    <title>Mutya Rice Mill | Premium Coco Pandan Rice</title>

    <!-- Added Favicon -->
    <link rel="icon" type="image/png" href="assets/uploads/pfp/Official Logo.png">

    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;600;700;800&display=swap');

        :root {
            --emerald-900: #166534;
            --emerald-800: #175529;
        }

        body {  
            font-family: 'Plus Jakarta Sans', sans-serif;
            overflow-x: hidden;
            -webkit-font-smoothing: antialiased;
        }

        /* Glassmorphism Effect */
        .glass {
            background: rgba(255, 255, 255, 0.03);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        /* Hero Text Gradient */
        .text-gradient {
            background: linear-gradient(to right, #ffffff, #e5c131);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        /* Responsive Container */
        .container-tight {
            max-width: 1280px;
            margin-left: auto;
            margin-right: auto;
            padding-left: 1.5rem;
            padding-right: 1.5rem;
        }

        /* Custom Scrollbar */
        ::-webkit-scrollbar {
            width: 6px;
        }

        ::-webkit-scrollbar-track {
            background: #f1f1f1;
        }

        ::-webkit-scrollbar-thumb {
            background: #166534;
            border-radius: 10px;
        }

        /* Scroll Animations */
        .fade-in-up {
            opacity: 0;
            transform: translateY(30px);
            transition: opacity 0.8s ease-out, transform 0.8s ease-out;
        }

        .fade-in-up.show {
            opacity: 1;
            transform: translateY(0);
        }

        .delay-100 {
            transition-delay: 100ms;
        }

        .delay-200 {
            transition-delay: 200ms;
        }

        .delay-300 {
            transition-delay: 300ms;
        }
    </style>
</head>

<body class="bg-[#F8FAFC] text-slate-900 relative">

    <nav class="glass bg-emerald-900/90 text-white sticky top-0 z-[100] transition-all duration-300 shadow-xl">
        <div class="max-w-7xl mx-auto px-6 lg:px-8 py-3 md:py-4 flex justify-between items-center">

            <!-- Logo Section with Name Beside It -->
            <a href="#home" class="flex items-center gap-3 md:gap-4 group cursor-pointer">
                <img src="assets/uploads/pfp/Official Logo.png" alt="Mutya Rice Mill Logo"
                    class="h-14 md:h-16 w-auto object-contain transition-transform duration-300 group-hover:scale-105">
                <div class="flex flex-col leading-none">
                    <span class="text-lg md:text-xl font-extrabold tracking-tight">Mutya Rice Mill</span>
                    <span
                        class="text-[9px] md:text-[10px] uppercase tracking-[0.2em] text-yellow-400 font-bold mt-1">Premium
                        Quality</span>
                </div>
            </a>

            <div class="hidden lg:flex gap-8 xl:gap-10 text-[12px] uppercase tracking-widest font-bold">
                <a href="#home" class="hover:text-yellow-400 transition-colors text-yellow-400">Home</a>
                <a href="#story" class="hover:text-yellow-400 transition-colors">Story</a>
                <a href="#products" class="hover:text-yellow-400 transition-colors">Products</a>
                <a href="#insights" class="hover:text-yellow-400 transition-colors">Insights</a>
                <a href="#reviews" class="hover:text-yellow-400 transition-colors">Reviews</a>
            </div>

            <div class="flex items-center gap-4">
                <a href="auth/login.php"
                    class="hidden sm:flex bg-white hover:bg-yellow-400 text-emerald-900 px-5 py-2.5 rounded-xl font-extrabold text-[11px] uppercase tracking-wider transition-all shadow-md active:scale-95 items-center gap-2">
                    <i class="fas fa-fingerprint"></i> Portal
                </a>
                <button onclick="toggleMobileMenu()" aria-label="Toggle mobile menu"
                    class="lg:hidden text-2xl p-2 hover:text-yellow-400 transition-colors">
                    <i class="fas fa-bars-staggered"></i>
                </button>
            </div>
        </div>

        <div id="mobileMenu" class="hidden lg:hidden bg-emerald-950 p-6 space-y-4 border-t border-emerald-800">
            <a href="#home" onclick="toggleMobileMenu()" class="block text-lg font-bold text-yellow-400">Home</a>
            <a href="#story" onclick="toggleMobileMenu()" class="block text-lg font-bold">Our Story</a>
            <a href="#products" onclick="toggleMobileMenu()" class="block text-lg font-bold">Products</a>
            <a href="#insights" onclick="toggleMobileMenu()" class="block text-lg font-bold">Insights</a>
            <a href="auth/login.php"
                class="block bg-yellow-400 text-emerald-900 p-4 rounded-xl text-center font-extrabold">Portal Login</a>
        </div>
    </nav>

    <header class="relative min-h-[80vh] flex items-center justify-center overflow-hidden bg-emerald-950" id="home">
        <div class="absolute inset-0 z-0">
            <img src="public/assets/img/iconmutya.jpg" class="w-full h-full object-cover opacity-20" alt="Background">
            <div class="absolute inset-0 bg-gradient-to-b from-emerald-950/40 via-emerald-950/70 to-emerald-950"></div>
        </div>

        <div class="container-tight grid lg:grid-cols-2 gap-12 lg:gap-16 items-center relative z-10 py-16 md:py-24">
            <div class="space-y-6 md:space-y-8 text-center lg:text-left fade-in-up">
                <div
                    class="inline-flex items-center gap-2 bg-emerald-800/40 border border-emerald-500/20 px-4 py-2 rounded-full backdrop-blur-md">
                    <span class="w-2 h-2 bg-yellow-400 rounded-full animate-pulse"></span>
                    <span class="text-[10px] md:text-xs font-black uppercase tracking-[0.2em] text-yellow-400">Authentic
                        Nueva Ecija Grains</span>
                </div>
                <h1
                    class="text-5xl md:text-7xl xl:text-8xl font-extrabold leading-tight md:leading-[1.1] tracking-tighter text-gradient">
                    Pure. Fresh.<br>Premium.
                </h1>
                <p class="text-base md:text-lg text-emerald-100/70 leading-relaxed max-w-lg mx-auto lg:mx-0 font-light">
                    Elevating your dining experience with <span class="text-yellow-400 font-semibold italic">Coco Pandan
                        Rice</span>, powered by tech-driven farming.
                </p>
                <div class="flex flex-wrap justify-center lg:justify-start gap-4 pt-4">
                    <a href="#story"
                        class="bg-yellow-400 hover:bg-yellow-300 text-emerald-950 px-8 py-4 rounded-2xl font-black text-xs md:text-sm uppercase tracking-widest transition-all shadow-lg hover:-translate-y-1">
                        Explore Our Story
                    </a>
                    <a href="#products"
                        class="glass px-8 py-4 rounded-2xl font-bold text-xs md:text-sm uppercase tracking-widest text-white hover:bg-white/10 transition-all">
                        View Products
                    </a>
                </div>
            </div>
            <div class="hidden lg:block relative fade-in-up delay-200">
                <div class="absolute -inset-10 bg-yellow-400/10 blur-[100px] rounded-full"></div>
                <img src="public/assets/img/bigas.jpg" alt="Coco Pandan"
                    class="rounded-[2.5rem] shadow-2xl border-[10px] border-white/5 relative z-10 transition-transform duration-700 hover:scale-[1.01]">
            </div>
        </div>
    </header>

    <!-- UPDATED STORY SECTION WITH LIGHTER FARMER BACKGROUND -->
    <section id="story" class="relative py-20 md:py-32 overflow-hidden bg-emerald-900">
        <!-- Background Image with Lighter Gradient Overlay -->
        <div class="absolute inset-0 z-0">
            <img src="assets/uploads/pfp/Farmer.jpg"
                class="w-full h-full object-cover object-center opacity-60 mix-blend-overlay"
                alt="Farmer in Rice Field">
            <!-- Lighter green fading to transparent -->
            <div class="absolute inset-0 bg-gradient-to-r from-emerald-900/95 via-emerald-800/80 to-emerald-700/40">
            </div>
        </div>

        <div class="container-tight grid lg:grid-cols-12 gap-12 lg:gap-20 items-center relative z-10">
            <!-- Text Content -->
            <div class="lg:col-span-7 space-y-6 md:space-y-8 fade-in-up">
                <div class="space-y-4">
                    <div
                        class="inline-flex items-center gap-2 bg-emerald-800/80 border border-emerald-500/30 px-5 py-2.5 rounded-full backdrop-blur-md shadow-lg">
                        <span class="text-[10px] md:text-xs font-black uppercase tracking-[0.2em] text-yellow-400">Our
                            Heritage</span>
                    </div>
                    <h2 class="text-4xl md:text-5xl lg:text-6xl font-extrabold tracking-tight leading-tight">
                        <span class="text-[#fef3c7]">Grown with Passion,</span> <br class="hidden md:block">
                        <span class="text-yellow-400">Milled with Precision.</span>
                    </h2>
                </div>
                <p
                    class="text-lg md:text-xl text-emerald-50 leading-relaxed font-light italic border-l-4 border-yellow-400 pl-6 drop-shadow-md">
                    "From San Isidro, Nueva Ecija—the Rice Granary of the Philippines—straight to your home."
                </p>
            </div>

            <!-- Image Content -->
            <div class="lg:col-span-5 relative fade-in-up delay-200">
                <!-- Main Image -->
                <div
                    class="aspect-[4/5] bg-emerald-700/50 rounded-[3rem] overflow-hidden shadow-2xl border-[6px] border-emerald-700/40 relative z-10">
                    <img src="assets/uploads/pfp/Coco Pandan.png" alt="Rice Mill" class="w-full h-full object-cover">
                </div>

                <!-- Floating Badge (Dark Glass Theme) -->
                <div
                    class="absolute -bottom-6 -left-6 md:-bottom-10 md:-left-10 glass bg-emerald-900/95 p-6 md:p-8 rounded-2xl md:rounded-3xl shadow-2xl border border-emerald-500/30 max-w-[200px] md:max-w-[240px] z-20">
                    <span class="text-3xl md:text-4xl font-black text-yellow-400">100%</span>
                    <p class="text-[10px] md:text-xs uppercase font-bold tracking-widest text-emerald-100/70 mt-2">
                        Locally Produced Organic Grain
                    </p>
                </div>

                <!-- Soft background glow -->
                <div class="absolute -inset-10 bg-yellow-400/10 blur-[80px] rounded-full z-0 pointer-events-none"></div>
            </div>
        </div>
    </section>

    <!-- NEW PRODUCTS SECTION (Clickable Cards) -->
    <section id="products" class="py-20 md:py-32 bg-emerald-50">
        <div class="container-tight">
            <div class="text-center mb-16 md:mb-20 space-y-4 fade-in-up">
                <h4 class="text-emerald-600 font-black uppercase tracking-[0.2em] text-xs">Our Offerings</h4>
                <h2 class="text-4xl md:text-5xl font-black text-slate-900 tracking-tighter">Premium Coco Pandan</h2>
            </div>

            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-8">
                <!-- Product 1 (Now a Clickable Link) -->
                <a href="https://m.me/100057608283015" target="_blank"
                    class="block bg-white rounded-[2.5rem] p-8 shadow-lg border border-slate-100 hover:-translate-y-2 transition-all duration-300 fade-in-up delay-100 flex flex-col h-full group cursor-pointer hover:shadow-xl hover:border-emerald-200">
                    <div
                        class="h-48 bg-emerald-100/50 rounded-3xl mb-6 flex items-center justify-center overflow-hidden p-2">
                        <img src="assets/uploads/pfp/Spoon.png" alt="5kg Rice Sack"
                            class="h-36 md:h-44 w-auto object-contain transition-transform duration-500 group-hover:scale-110 drop-shadow-sm">
                    </div>
                    <div class="flex-grow">
                        <h3
                            class="font-black text-2xl text-slate-900 mb-2 group-hover:text-emerald-700 transition-colors">
                            5kg Sack</h3>
                        <p class="text-slate-500 text-sm leading-relaxed">Perfect for small families and weekly
                            consumption. Ensures you always have fresh grains on hand.</p>
                    </div>
                </a>

                <!-- Product 2 (Featured & Clickable) -->
                <a href="https://m.me/100057608283015" target="_blank"
                    class="block bg-white rounded-[2.5rem] p-8 shadow-2xl border-2 border-emerald-900 hover:-translate-y-2 transition-all duration-300 relative fade-in-up delay-200 flex flex-col h-full group cursor-pointer hover:shadow-emerald-900/20">
                    <div
                        class="absolute -top-4 right-8 bg-yellow-400 text-emerald-900 text-[10px] font-black uppercase tracking-widest px-4 py-1.5 rounded-full shadow-lg">
                        Best Seller</div>
                    <div
                        class="h-48 bg-emerald-100/50 rounded-3xl mb-6 flex items-center justify-center overflow-hidden p-2">
                        <img src="assets/uploads/pfp/Rice Grain.png" alt="25kg Rice Sack"
                            class="h-36 md:h-44 w-auto object-contain transition-transform duration-500 group-hover:scale-110 drop-shadow-sm">
                    </div>
                    <div class="flex-grow">
                        <h3
                            class="font-black text-2xl text-slate-900 mb-2 group-hover:text-emerald-700 transition-colors">
                            25kg Sack</h3>
                        <p class="text-slate-500 text-sm leading-relaxed">Ideal for standard households and monthly
                            supplies. Our most popular choice for everyday dining.</p>
                    </div>
                </a>

                <!-- Product 3 (Clickable) -->
                <a href="https://m.me/100057608283015" target="_blank"
                    class="block bg-white rounded-[2.5rem] p-8 shadow-lg border border-slate-100 hover:-translate-y-2 transition-all duration-300 fade-in-up delay-300 flex flex-col h-full group cursor-pointer hover:shadow-xl hover:border-emerald-200">
                    <div
                        class="h-48 bg-emerald-100/50 rounded-3xl mb-6 flex items-center justify-center overflow-hidden p-2">
                        <img src="assets/uploads/pfp/Sack.png" alt="50kg Rice Sack"
                            class="h-36 md:h-44 w-auto object-contain transition-transform duration-500 group-hover:scale-110 drop-shadow-sm">
                    </div>
                    <div class="flex-grow">
                        <h3
                            class="font-black text-2xl text-slate-900 mb-2 group-hover:text-emerald-700 transition-colors">
                            50kg Sack</h3>
                        <p class="text-slate-500 text-sm leading-relaxed">The economical wholesale size. Perfect
                            for commercial businesses, eateries, and large gatherings.</p>
                    </div>
                </a>
            </div>

            <!-- New Master Call to Action -->
            <div class="mt-16 text-center fade-in-up delay-300">
                <a href="https://m.me/100057608283015" target="_blank"
                    class="inline-flex items-center gap-3 bg-emerald-900 hover:bg-emerald-800 text-white px-10 py-5 rounded-full font-black text-sm uppercase tracking-widest transition-all shadow-xl hover:-translate-y-1">
                    <i class="fab fa-facebook-messenger text-xl text-yellow-400"></i>
                    Inquire About Pricing
                </a>
            </div>
        </div>
    </section>

    <section id="insights"
        class="bg-gradient-to-br from-emerald-950 via-[#166534] to-emerald-900 py-20 md:py-32 text-white relative overflow-hidden">
        <div
            class="absolute top-0 right-0 w-[300px] md:w-[500px] h-[300px] md:h-[500px] bg-yellow-400/5 blur-[150px] rounded-full">
        </div>
        <div class="container-tight relative z-10">
            <h2
                class="text-center text-3xl md:text-5xl lg:text-6xl font-black mb-16 md:mb-24 tracking-tighter fade-in-up">
                Powered
                by Excellence</h2>
            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6 md:gap-8">
                <div
                    class="fade-in-up delay-100 p-8 md:p-10 rounded-[2.5rem] bg-emerald-800/20 border border-emerald-500/20 hover:bg-emerald-800/40 hover:border-yellow-400/30 transition-all duration-500 group">
                    <div
                        class="w-12 h-12 bg-yellow-400 rounded-xl mb-6 flex items-center justify-center text-emerald-950 text-xl group-hover:scale-110 transition-transform">
                        <i class="fas fa-users"></i>
                    </div>
                    <h3 class="font-black text-3xl md:text-4xl text-white mb-4">60 Employees</h3>
                    <p class="text-emerald-100/60 text-sm md:text-base leading-relaxed">Hardworking and Organized Filipino employees in unison.</p>
                </div>
                <div
                    class="fade-in-up delay-200 p-8 md:p-10 rounded-[2.5rem] bg-emerald-800/20 border border-emerald-500/20 hover:bg-emerald-800/40 hover:border-yellow-400/30 transition-all duration-500 lg:mt-10 group">
                    <div
                        class="w-12 h-12 bg-yellow-400 rounded-xl mb-6 flex items-center justify-center text-emerald-950 text-xl group-hover:scale-110 transition-transform">
                        <i class="fas fa-box-open"></i>
                    </div>
                    <h3 class="font-black text-3xl md:text-4xl text-white mb-4">25K Sacks</h3>
                    <p class="text-emerald-100/60 text-sm md:text-base leading-relaxed">Monthly capacity driven by
                        precise management.</p>
                </div>
                <div
                    class="fade-in-up delay-300 p-8 md:p-10 rounded-[2.5rem] bg-emerald-800/20 border border-emerald-500/20 hover:bg-emerald-800/40 hover:border-yellow-400/30 transition-all duration-500 group">
                    <div
                        class="w-12 h-12 bg-yellow-400 rounded-xl mb-6 flex items-center justify-center text-emerald-950 text-xl group-hover:scale-110 transition-transform">
                        <i class="fas fa-microchip"></i>
                    </div>
                    <h3 class="font-black text-3xl md:text-4xl text-white mb-4">Smart Mill</h3>
                    <p class="text-emerald-100/60 text-sm md:text-base leading-relaxed">Data-driven processing to
                        eliminate waste and deliver 100% fresh rice.</p>
                </div>
            </div>
        </div>
    </section>

    <section id="reviews" class="py-20 md:py-32">
        <div class="container-tight">
            <div class="text-center mb-16 md:mb-20 space-y-4 fade-in-up">
                <h2 class="text-4xl md:text-5xl font-black text-slate-900 tracking-tighter">Trusted by Thousands</h2>
                <div class="flex justify-center text-yellow-400 gap-1 text-sm">
                    <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i
                        class="fas fa-star"></i><i class="fas fa-star"></i>
                    <span class="text-slate-400 font-bold ml-2">4.9/5 Average Rating</span>
                </div>
            </div>
            <div class="grid lg:grid-cols-2 gap-6 md:gap-10">
                <div
                    class="fade-in-up delay-100 bg-white p-8 md:p-12 rounded-[2.5rem] shadow-xl border border-slate-100 hover:bg-emerald-50 transition-all">
                    <p class="text-lg md:text-xl text-slate-700 leading-relaxed italic">"Sobrang sarap at malambot!
                        Favorite ko talaga ang Coco Pandan Rice ng Mutya. Consistent quality every time."</p>
                    <div class="mt-10 flex items-center gap-4">
                        <div
                            class="w-12 h-12 bg-emerald-100 rounded-xl flex items-center justify-center font-black text-emerald-600">
                            AL</div>
                        <div>
                            <p class="font-black text-slate-900">Ate Liza</p>
                            <p class="text-[9px] uppercase tracking-widest font-black text-emerald-600">Loyal Customer
                            </p>
                        </div>
                    </div>
                </div>
                <div
                    class="fade-in-up delay-200 bg-white p-8 md:p-12 rounded-[2.5rem] shadow-xl border border-slate-100 hover:bg-emerald-50 transition-all">
                    <p class="text-lg md:text-xl text-slate-700 leading-relaxed italic">"Masarap Talaga ang bigas sa
                        Mutya Ricemill! Solid!"</p>
                    <div class="mt-10 flex items-center gap-4">
                        <div
                            class="w-12 h-12 bg-yellow-100 rounded-xl flex items-center justify-center font-black text-yellow-700">
                            JD</div>
                        <div>
                            <p class="font-black text-slate-900">Martha Dela Cruz</p>
                            <p class="text-[9px] uppercase tracking-widest font-black text-yellow-600">Loyal Costumer
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="contact" class="px-6 mb-20 fade-in-up">
        <div
            class="container-tight bg-emerald-900 rounded-[3rem] p-12 md:p-24 text-center text-white relative overflow-hidden shadow-2xl">
            <div class="absolute inset-0 opacity-10">
                <img src="https://images.unsplash.com/photo-1536633396567-6d4a0099968a?auto=format&fit=crop&q=80"
                    class="w-full h-full object-cover">
            </div>
            <div class="relative z-10 space-y-8 md:space-y-10">
                <h2 class="text-4xl md:text-6xl font-black tracking-tighter">Experience Rice, <br
                        class="hidden md:block">Redefined.</h2>

                <!-- Contact Details Here -->
                <div
                    class="flex flex-col sm:flex-row justify-center items-center gap-4 md:gap-6 text-sm md:text-base pt-2">
                    <div
                        class="flex items-center gap-3 bg-white/10 backdrop-blur-md px-6 py-3 rounded-full border border-white/20">
                        <i class="fas fa-phone text-yellow-400"></i>
                        <span class="font-bold tracking-widest">0960 560 9749</span>
                    </div>
                    <div
                        class="flex items-center gap-3 bg-white/10 backdrop-blur-md px-6 py-3 rounded-full border border-white/20">
                        <i class="fas fa-clock text-yellow-400"></i>
                        <span class="font-bold tracking-widest uppercase text-xs md:text-sm">Mon-Sat, Open 24/7</span>
                    </div>
                </div>

                <div class="flex flex-wrap justify-center gap-3">
                    <a href="https://m.me/100057608283015" target="_blank"
                        class="bg-yellow-400 hover:bg-white text-emerald-950 px-10 py-5 rounded-2xl font-black text-[11px] uppercase tracking-widest transition-all shadow-xl hover:-translate-y-1">
                        Message Us Directly
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- NEW EXPANDED FOOTER -->
    <footer class="bg-slate-50 border-t border-slate-200 pt-16 pb-10">
        <div class="container-tight">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-12 text-center md:text-left mb-12">
                <!-- Brand Info -->
                <div class="space-y-4">
                    <div class="flex items-center justify-center md:justify-start gap-3">
                        <img src="assets/uploads/pfp/Official Logo.png" alt="Logo" class="h-14 w-auto object-contain">
                        <span class="text-xl font-extrabold tracking-tight text-emerald-900">Mutya Rice Mill</span>
                    </div>
                </div>

                <!-- Quick Links -->
                <div class="space-y-4">
                    <h4 class="font-black text-slate-900 uppercase tracking-widest text-xs">Quick Links</h4>
                    <div class="flex flex-col space-y-2 text-sm text-slate-500">
                        <a href="#story" class="hover:text-emerald-600 transition-colors">Our Story</a>
                        <a href="#products" class="hover:text-emerald-600 transition-colors">Products</a>
                        <a href="#insights" class="hover:text-emerald-600 transition-colors">Insights</a>
                        <a href="auth/login.php" class="hover:text-emerald-600 transition-colors font-bold">Staff
                            Login</a>
                    </div>
                </div>

                <!-- Contact Info -->
                <div class="space-y-4">
                    <h4 class="font-black text-slate-900 uppercase tracking-widest text-xs">Get In Touch</h4>
                    <div class="flex flex-col space-y-3 text-sm text-slate-500 items-center md:items-start">
                        <div class="flex items-center gap-3">
                            <i class="fas fa-location-dot text-emerald-600 w-5 text-center"></i>
                            <span>San Isidro, Nueva Ecija</span>
                        </div>
                        <div class="flex items-center gap-3">
                            <i class="fas fa-phone text-emerald-600 w-5 text-center"></i>
                            <span>0960 560 9749</span>
                        </div>
                        <div class="pt-2">
                            <a href="https://www.facebook.com/profile.php?id=100057608283015" target="_blank"
                                class="inline-flex w-10 h-10 rounded-full border border-slate-200 items-center justify-center text-slate-600 hover:bg-emerald-900 hover:text-white transition-all hover:border-emerald-900">
                                <i class="fab fa-facebook-f"></i>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="text-center pt-8 border-t border-slate-200">
                <p class="text-[9px] uppercase tracking-[0.3em] font-black text-slate-400">© 2026 Mutya Rice Mill. All
                    Rights Reserved.</p>
            </div>
        </div>
    </footer>

    <script>
        // Mobile Menu Toggle
        function toggleMobileMenu() {
            const menu = document.getElementById('mobileMenu');
            menu.classList.toggle('hidden');
        }

        // Navbar Scroll Effect
        window.addEventListener('scroll', function () {
            const nav = document.querySelector('nav');
            if (window.scrollY > 50) {
                nav.classList.add('py-1', 'md:py-2', 'bg-emerald-900/95');
                nav.classList.remove('py-3', 'md:py-4');
            } else {
                nav.classList.add('py-3', 'md:py-4');
                nav.classList.remove('py-1', 'md:py-2', 'bg-emerald-900/95');
            }
        });

        // Scroll Animations Observer
        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('show');
                }
            });
        }, {
            threshold: 0.1 // Triggers when 10% of the element is visible
        });

        const hiddenElements = document.querySelectorAll('.fade-in-up');
        hiddenElements.forEach((el) => observer.observe(el));
    </script>
</body>

</html>