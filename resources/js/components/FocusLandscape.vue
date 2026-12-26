<script setup>
defineProps({ scene: { type: String, required: true } });
</script>

<template>
    <div class="landscape pointer-events-none select-none" :class="scene" aria-hidden="true">
        <template v-if="scene === 'walk'">
            <svg class="sunset" viewBox="0 0 100 100">
                <circle cx="50" cy="50" r="43" fill="#fff1b4" />
                <path d="M2 62H98M6 71H94M12 81H88" stroke="var(--sunset)" stroke-width="3" />
            </svg>
            <svg class="peaks" viewBox="0 0 1000 300" preserveAspectRatio="none">
                <path fill="var(--far)" d="M0 67L64 130L139 102L261 193L415 109L460 125L602 23L711 129L787 92L811 104L926 38L1000 87V300H0Z" />
                <path fill="#ffddba" opacity=".7" d="M534 72L602 23L663 82L612 55L604 71L577 56ZM871 70L926 38L977 72L939 62L915 76L918 57Z" />
                <path fill="var(--near)" d="M0 131L98 178L182 151L322 212L459 159L531 173L627 110L681 123L808 68L887 147L1000 104V300H0Z" />
                <path fill="var(--far)" d="M0 208H1000V300H0Z" />
                <path d="M555 226H649M446 247H552M833 220H943M895 228H972M134 218H213M38 234H176" stroke="#ffd290" opacity=".53" stroke-width="3" stroke-linecap="round" />
            </svg>
            <svg class="passing" viewBox="0 0 1200 200" preserveAspectRatio="none">
                <defs>
                    <path id="trail-fir" d="M0 -118L-18 -74H-10L-26 -40H-16L-34 -7H-4V0H4V-7H34L16 -40H26L10 -74H18Z" />
                    <g id="trail-bank">
                        <path d="M0 167Q90 135 188 159T382 167T600 167V200H0Z" />
                        <use href="#trail-fir" transform="translate(31 161) scale(.75)" />
                        <use href="#trail-fir" transform="translate(78 155) scale(1.15)" />
                        <use href="#trail-fir" transform="translate(127 159) scale(.6)" />
                        <use href="#trail-fir" transform="translate(385 169) scale(.54)" />
                        <use href="#trail-fir" transform="translate(418 165) scale(.87)" />
                        <use href="#trail-fir" transform="translate(503 160) scale(.44)" />
                    </g>
                </defs>
                <use href="#trail-bank" />
                <use href="#trail-bank" x="600" />
            </svg>
            <svg class="flock" viewBox="0 0 116 60" fill="none" stroke="var(--trees)" stroke-width="3" stroke-linecap="round">
                <path d="M3 19Q15 16 21 27Q28 15 39 16M56 7Q65 6 70 13Q76 5 85 4M84 37Q93 38 99 46Q104 38 113 37" />
            </svg>
        </template>

        <template v-else>
            <svg class="sky absolute inset-0 size-full" viewBox="0 0 1000 460" preserveAspectRatio="xMidYMid slice">
                <defs>
                    <path id="sky-cloud" d="M0 23Q0 12 15 12Q24 -10 46 5Q64 -3 71 14Q88 12 90 23Z" />
                    <path id="sky-star" d="M0 -6Q1 -1 5 0Q1 1 0 6Q-1 1 -5 0Q-1 -1 0 -6" />
                </defs>
                <g class="clouds" fill="currentColor">
                    <use href="#sky-cloud" transform="translate(15 169) scale(1.2)" />
                    <use href="#sky-cloud" transform="translate(442 202) scale(.65)" />
                    <use href="#sky-cloud" transform="translate(845 142) scale(1.35)" />
                </g>
                <g class="stars" fill="currentColor">
                    <use href="#sky-star" x="65" y="116" />
                    <use href="#sky-star" x="445" y="88" />
                    <use href="#sky-star" x="623" y="140" />
                    <use href="#sky-star" x="947" y="196" />
                    <path d="M20 60h3m106 54h2m218 -19h3m34 70h2m88 -110h3m53 65h2m34 -84h2m6 137h2m85 -79h2m106 15h2m92 10h2m106 -59h2" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                </g>
            </svg>
            <svg v-if="scene === 'breeze'" class="gust" viewBox="0 0 100 50">
                <path d="M0 28C23 8 59 51 74 20C80 5 58 4 64 18C67 26 85 23 99 13" />
                <path d="M16 32Q44 43 58 39" />
            </svg>
            <svg class="orb" viewBox="0 0 64 64">
                <circle class="dark:hidden" cx="32" cy="32" r="24" fill="#ffd57e" />
                <path class="hidden dark:block" d="M43 5A28 28 0 1 0 59 44A24 24 0 0 1 43 5" fill="#ffe6a1" />
            </svg>
            <svg class="hills" viewBox="0 0 1000 235" preserveAspectRatio="none">
                <defs>
                    <linearGradient id="ridge" x2="0" y2="1">
                        <stop stop-color="var(--botanical-hill-1)" />
                        <stop offset="1" stop-color="var(--botanical-hill-2)" />
                    </linearGradient>
                    <linearGradient id="spruce" x2=".86" y2=".5">
                        <stop stop-color="var(--botanical-tree-1)" />
                        <stop offset="1" stop-color="var(--botanical-tree-2)" />
                    </linearGradient>
                    <g id="pine">
                        <path d="M-3 0V-35H3V0" fill="var(--botanical-tree-2)" />
                        <path d="M0 -89Q4 -89 15 -60Q17 -54 10 -54L21 -33Q23 -28 16 -28L26 -14Q29 -7 0 -9Q-29 -7 -26 -14L-16 -28Q-23 -28 -21 -33L-10 -54Q-17 -54 -15 -60Q-4 -89 0 -89" fill="url(#spruce)" />
                        <path d="M-12 -54Q0 -51 12 -54M-17 -28Q0 -24 17 -28" stroke="var(--botanical-hill-1)" stroke-width="2" fill="none" opacity=".5" />
                    </g>
                    <g id="grove">
                        <use href="#pine" transform="translate(0 4) scale(.72)" />
                        <use href="#pine" x="32" />
                        <use href="#pine" transform="translate(61 4) scale(.54)" />
                    </g>
                </defs>
                <path d="M0 38Q100 68 174 128T432 112Q511 60 564 74T764 132T1000 10V235H0Z" fill="url(#ridge)" opacity=".52" />
                <g opacity=".48">
                    <use href="#grove" transform="translate(395 144) scale(.53)" />
                    <use href="#grove" transform="translate(530 118) scale(.67)" />
                    <use href="#grove" transform="translate(872 136) scale(.82)" />
                    <path d="M0 90C230 139 312 198 460 129S710 212 1000 70V235H0Z" fill="url(#ridge)" />
                </g>
                <path d="M0 170C195 126 244 236 435 165S787 233 1000 130V235H0Z" fill="var(--botanical-hill-1)" opacity=".84" />
                <g opacity=".86">
                    <use href="#grove" transform="translate(3 187) scale(1.35)" />
                    <use class="center-grove" href="#grove" transform="translate(462 185) scale(.96)" />
                    <use href="#grove" transform="translate(924 165) scale(1.36)" />
                    <path d="M0 152C210 237 420 159 565 182S811 218 1000 141V235H0Z" fill="var(--botanical-hill-2)" />
                </g>
                <path d="M0 191Q160 227 337 206T632 218T1000 185V235H0Z" fill="url(#spruce)" opacity=".76" />
            </svg>
            <span v-if="scene !== 'still'" class="meteor hidden dark:block" />
        </template>
        <div v-if="scene === 'breeze'" class="motes absolute inset-0">
            <span v-for="leaf in 4" :key="'leaf-' + leaf" class="leaf" :style="{ animationDelay: -leaf * 3.6 + 's', top: 22 + leaf * 9 + '%' }" />
            <i v-for="n in 10" :key="n" :style="{ left: n * 9 + '%', bottom: (n * 13) % 23 + 6 + '%', animationDelay: -n * 1.7 + 's' }" />
        </div>
    </div>
</template>

<style scoped>
.landscape {
    position: absolute;
    grid-area: 1 / 1 / 3 / -1;
    inset: -1rem -.5rem -2rem;
    overflow: hidden;
    z-index: -1;
    mask-image: linear-gradient(black 82%, transparent);
    background: radial-gradient(ellipse at 63% 76%, color-mix(in srgb, var(--brand-accent) 24%, transparent), transparent 68%);
}

.walk {
    --sky: #ffecd0;
    --sunset: #ffb16c;
    --far: #db8d71;
    --near: #aa7067;
    --trees: #4e5551;
    --shade: #fff2da;
    background: linear-gradient(165deg, var(--sky) 12%, var(--sunset) 65%, var(--far));
}

:is(.dark *) .walk {
    --sky: #342e51;
    --sunset: #dd795c;
    --far: #925765;
    --near: #583f59;
    --trees: #302a40;
    --shade: #1c1e30;
}

.sunset {
    position: absolute;
    right: 5%;
    top: 26%;
    width: clamp(3.5rem, 12cqw, 8rem);
    filter: drop-shadow(0 0 24px #ffcb6c);
}

.peaks, .passing {
    position: absolute;
    bottom: 0;
    width: 100%;
    height: 62%;
}

.passing {
    width: 200%;
    max-width: none;
    height: 45%;
    fill: var(--trees);
    transform: translateX(-15%);
    animation: pass 16s linear infinite;
}

.flock {
    position: absolute;
    top: 33%;
    left: 6%;
    width: 18%;
    animation: soar 8s ease-in-out infinite alternate;
}

@keyframes pass {
    from { transform: translateX(-50%); }
    to { transform: translateX(0); }
}

@keyframes soar {
    to { transform: translate(24%, -15%); }
}

.hills {
    position: absolute;
    bottom: 0;
    width: 100%;
    height: 50%;
}

.center-grove { display: none; }
.clouds { color: #fff; opacity: .58; }
.stars { color: var(--brand-accent); opacity: .46; }
:is(.dark *) .clouds { color: #9accbe; opacity: .1; }
:is(.dark *) .stars { color: #ffefbf; opacity: .85; }

.orb {
    position: absolute;
    top: 29%;
    right: 8%;
    width: clamp(2rem, 6cqw, 4rem);
    filter: drop-shadow(0 0 14px #ffcf65aa);
}

.gust {
    position: absolute;
    top: 39%;
    left: 2%;
    width: 19%;
    stroke: var(--brand-accent);
    stroke-width: 1.4;
    stroke-linecap: round;
    stroke-dasharray: 55 200;
    fill: none;
    animation: gust 6s ease-in-out infinite;
    opacity: 0;
}

.meteor {
    position: absolute;
    top: 9%;
    right: 45%;
    width: 11%;
    height: 2px;
    background: linear-gradient(90deg, #ffefb5, transparent);
    border-radius: 50%;
    opacity: 0;
    animation: meteor 10s ease-out -3s infinite;
}

@keyframes meteor {
    0% { transform: translate(55%, -25px) rotate(-24deg); opacity: 0; }
    4% { opacity: .85; }
    14%, 100% { transform: translate(-95%, 45px) rotate(-24deg); opacity: 0; }
}

@keyframes gust {
    0% { stroke-dashoffset: 55; opacity: 0; }
    20% { opacity: .85; }
    60%, 100% { stroke-dashoffset: -155; opacity: 0; }
}

.landscape:not(.still) .clouds {
    animation: breeze 21s ease-in-out infinite alternate;
}

.landscape:not(.still) .stars {
    animation: gleam 4s ease-in-out infinite alternate;
}

.motes i {
    position: absolute;
    height: 4px;
    width: 4px;
    border-radius: 100%;
    background: #fff4bd;
    box-shadow: 0 0 7px 2px #ffd47299;
    animation: rise 6s ease-in-out infinite;
}

.leaf {
    position: absolute;
    left: 0;
    opacity: 0;
    animation: sail 14s linear infinite;
}

.leaf, .motes i:nth-child(3n) {
    height: 8px;
    width: 13px;
    background: var(--brand-accent);
    border-radius: 90% 0;
    box-shadow: inset 0 3px 0 #fcffc847;
}

.motes i:nth-child(3n) { animation-duration: 9s; }

@keyframes sail {
    0% { transform: translate(-2cqw, 5px) rotate(-20deg); }
    12%, 85% { opacity: .8; }
    32% { transform: translate(30cqw, -18px) rotate(40deg) rotateX(180deg); }
    60% { transform: translate(58cqw, 12px) rotate(-60deg) rotateX(320deg); }
    100% { transform: translate(104cqw, -24px) rotate(20deg) rotateX(540deg); }
}

@keyframes breeze {
    from { transform: translateX(-3%); }
    to { transform: translateX(6%); }
}

@keyframes gleam {
    to { opacity: .24; }
}

@keyframes rise {
    0% { opacity: 0; transform: translate(-2cqw, 12px) rotate(-15deg); }
    35% { opacity: .95; }
    65% { opacity: .7; transform: translate(1cqw, -22px) rotate(50deg); }
    100% { opacity: 0; transform: translate(4cqw, -44px) rotate(5deg); }
}

@container (width >= 33rem) {
    .walk::after {
        content: '';
        position: absolute;
        inset: 0;
        background: linear-gradient(90deg, var(--shade) 0%, color-mix(in srgb, var(--shade) 88%, transparent) 32%, transparent 67%);
    }

    .passing { animation-duration: 24s; }
    .sunset { top: 19%; right: 3%; }
    .flock { left: 50%; top: 22%; width: 11%; }
    .center-grove { display: inline; }

    .landscape {
        grid-area: auto;
        inset: 0;
        mask-image: none;
    }

    .gust {
        left: 45%;
        top: 45%;
        width: 12%;
    }

    .orb {
        top: 17%;
        right: 6%;
    }
}
</style>
