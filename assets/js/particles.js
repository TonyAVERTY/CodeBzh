/* CodeBzh — Fond animé (particules) des pages de connexion */
(function(){
    const canvas = document.getElementById('particles');
    const ctx    = canvas.getContext('2d');
    let W, H, pts;
    const N = 70, LINK = 130, SPEED = 0.4;
    const COL = '124,58,237';

    function resize(){ W = canvas.width = innerWidth; H = canvas.height = innerHeight; }

    function rand(a,b){ return Math.random()*(b-a)+a; }

    function mkPt(){ return { x:rand(0,W), y:rand(0,H), vx:rand(-SPEED,SPEED), vy:rand(-SPEED,SPEED), r:rand(1.5,3) }; }

    function init(){ resize(); pts = Array.from({length:N}, mkPt); }

    function draw(){
        ctx.clearRect(0,0,W,H);
        /* Lignes de connexion */
        for(let i=0;i<N;i++){
            for(let j=i+1;j<N;j++){
                const dx=pts[i].x-pts[j].x, dy=pts[i].y-pts[j].y;
                const d=Math.sqrt(dx*dx+dy*dy);
                if(d<LINK){
                    ctx.beginPath();
                    ctx.moveTo(pts[i].x,pts[i].y);
                    ctx.lineTo(pts[j].x,pts[j].y);
                    ctx.strokeStyle=`rgba(${COL},${(1-d/LINK)*0.25})`;
                    ctx.lineWidth=0.8;
                    ctx.stroke();
                }
            }
        }
        /* Points */
        for(const p of pts){
            ctx.beginPath();
            ctx.arc(p.x,p.y,p.r,0,Math.PI*2);
            ctx.fillStyle=`rgba(${COL},0.55)`;
            ctx.fill();
            p.x+=p.vx; p.y+=p.vy;
            if(p.x<0||p.x>W) p.vx*=-1;
            if(p.y<0||p.y>H) p.vy*=-1;
        }
        requestAnimationFrame(draw);
    }

    window.addEventListener('resize', ()=>{ resize(); });
    init(); draw();
})();
