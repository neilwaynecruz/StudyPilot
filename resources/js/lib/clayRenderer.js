// Unit sphere normals double as the rounded corners of the book and headphones.
const vertex = `
attribute vec3 normal;
uniform vec3 center, radius, angles;
uniform float corner;
varying mediump vec3 lightNormal;

void main() {
    vec3 c = cos(angles), s = sin(angles);
    mat3 rotation =
        mat3(c.y,0.,-s.y, 0.,1.,0., s.y,0.,c.y) *
        mat3(1.,0.,0., 0.,c.x,s.x, 0.,-s.x,c.x) *
        mat3(c.z,s.z,0., -s.z,c.z,0., 0.,0.,1.);
    vec3 point = corner > 0.
        ? sign(normal)*(radius-corner) + normal*corner
        : normal*radius;
    lightNormal = rotation * (corner > 0. ? normal : normalize(normal/radius));
    vec3 world = center + rotation * point;
    gl_Position = vec4(world.x / 220., (world.y - world.z*.10) / 170., -world.z / 300., 1.);
}`;

const fragment = `
precision mediump float;
uniform vec3 color;
varying mediump vec3 lightNormal;

void main() {
    vec3 n = normalize(lightNormal);
    float key = dot(n, normalize(vec3(-.6,.85,.65)));
    float glow = max(0.,dot(n, normalize(vec3(-.32,.54,1.))));
    float rim = pow(1.-max(0., n.z), 3.) * max(0., n.y+.25);
    vec3 clay = color * (.72 + .29*key + .045*n.y)
        + vec3(.045,.083,.075) * (1.-key)
        + .08*pow(glow,14.) + vec3(.18,.26,.19)*rim;
    gl_FragColor = vec4(clay,1.);
}`;

export function createClayRenderer(canvas) {
    const gl = canvas.getContext('webgl', { antialias: true, alpha: true });
    if (!gl) return canvasRenderer(canvas);

    const program = gl.createProgram();
    for (const [type, source] of [[gl.VERTEX_SHADER, vertex], [gl.FRAGMENT_SHADER, fragment]]) {
        const shader = gl.createShader(type);
        gl.shaderSource(shader, source);
        gl.compileShader(shader);
        gl.attachShader(program, shader);
        gl.deleteShader(shader);
    }
    gl.linkProgram(program);
    if (!gl.getProgramParameter(program, gl.LINK_STATUS)) {
        gl.deleteProgram(program);
        return null;
    }
    gl.useProgram(program);
    gl.enable(gl.DEPTH_TEST);

    const normals = [];
    const steps = 40;
    for (let i = 0; i < steps / 2; i++) {
        for (let j = 0; j <= steps; j++) {
            // Alternate the winding to join latitude strips without gaps.
            const longitude = ((i % 2 ? steps - j : j) + .5) * Math.PI * 2 / steps;
            for (const row of [i, i + 1]) {
                const latitude = row * Math.PI * 2 / steps - Math.PI / 2;
                const radius = row === 0 || row === steps / 2 ? 0 : Math.cos(latitude);
                normals.push(Math.cos(longitude) * radius, Math.sin(latitude), Math.sin(longitude) * radius);
            }
        }
    }

    const buffer = gl.createBuffer();
    gl.bindBuffer(gl.ARRAY_BUFFER, buffer);
    gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(normals), gl.STATIC_DRAW);
    const normal = gl.getAttribLocation(program, 'normal');
    gl.enableVertexAttribArray(normal);
    gl.vertexAttribPointer(normal, 3, gl.FLOAT, false, 0, 0);
    const [center, radius, color, angles, corner] = ['center', 'radius', 'color', 'angles', 'corner']
        .map(name => gl.getUniformLocation(program, name));

    return {
        clear() {
            gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);
        },
        shape(tint, x, y, z, w, h, depth, roll = 0, yaw = 0, pitch = 0, rounding = 0) {
            gl.uniform3f(center, x, y, z);
            gl.uniform3f(radius, w, h, depth);
            gl.uniform3f(color, (tint >> 16) / 255, (tint >> 8 & 255) / 255, (tint & 255) / 255);
            gl.uniform3f(angles, pitch, yaw, roll);
            gl.uniform1f(corner, rounding);
            gl.drawArrays(gl.TRIANGLE_STRIP, 0, normals.length / 3);
        },
        dispose() {
            gl.deleteBuffer(buffer);
            gl.deleteProgram(program);
        },
    };
}

// Reuse the model's poses on devices without WebGL.
function canvasRenderer(canvas) {
    const ctx = canvas.getContext('2d');
    if (!ctx) return null;
    ctx.setTransform(canvas.width / 440, 0, 0, canvas.height / 340, canvas.width / 2, canvas.height / 2);

    return {
        flat: true,
        clear() {
            ctx.clearRect(-220, -170, 440, 340);
        },
        shape(tint, x, y, z, w, h, depth, roll = 0, yaw = 0, pitch = 0, rounding = 0) {
            ctx.save();
            ctx.translate(x, -y + z * .1);
            ctx.rotate(-roll);
            ctx.scale(w * Math.cos(yaw), h * Math.cos(pitch));
            const color = '#' + tint.toString(16).padStart(6, '0');
            const light = ctx.createRadialGradient(-.35, -.5, 0, 0, 0, 1.3);
            light.addColorStop(0, '#ffffff38');
            light.addColorStop(.5, '#ffffff00');
            light.addColorStop(1, '#002b2980');
            ctx.beginPath();
            if (rounding) {
                ctx.roundRect(-1, -1, 2, 2, rounding / Math.min(w, h));
            } else {
                ctx.arc(0, 0, 1, 0, 2 * Math.PI);
            }
            ctx.fillStyle = color;
            ctx.fill();
            ctx.fillStyle = light;
            ctx.fill();
            ctx.restore();
        },
    };
}
