/**
 * Minimal ambient declaration for `three` used by the embedded 3D promo film.
 * Avoids adding `@types/three` as a new devDependency.
 */
declare module 'three' {
    export type AnyThreeObject = any;

    export class Color {
        constructor(...args: any[]);
        [key: string]: any;
    }
    export class Vector2 {
        constructor(...args: any[]);
        [key: string]: any;
    }
    export class Vector3 {
        constructor(...args: any[]);
        [key: string]: any;
    }
    export class Object3D {
        [key: string]: any;
    }
    export class Group extends Object3D {
        constructor(...args: any[]);
    }
    export class Mesh extends Object3D {
        constructor(...args: any[]);
        isMesh?: boolean;
        geometry?: any;
        material?: Material | Material[];
    }
    export class InstancedMesh extends Mesh {
        constructor(...args: any[]);
    }
    export class Points extends Object3D {
        constructor(...args: any[]);
    }
    export class Scene extends Object3D {
        constructor(...args: any[]);
    }
    export class Camera extends Object3D {
        constructor(...args: any[]);
    }
    export class PerspectiveCamera extends Camera {
        constructor(...args: any[]);
    }
    export class Material {
        dispose?: () => void;
        [key: string]: any;
    }
    export class MeshStandardMaterial extends Material {
        constructor(...args: any[]);
    }
    export class MeshPhysicalMaterial extends Material {
        constructor(...args: any[]);
    }
    export class MeshBasicMaterial extends Material {
        constructor(...args: any[]);
    }
    export class MeshLambertMaterial extends Material {
        constructor(...args: any[]);
    }
    export class ShaderMaterial extends Material {
        constructor(...args: any[]);
    }
    export class PointsMaterial extends Material {
        constructor(...args: any[]);
    }
    export class BufferGeometry {
        constructor(...args: any[]);
        [key: string]: any;
    }
    export class BoxGeometry extends BufferGeometry {
        constructor(...args: any[]);
    }
    export class SphereGeometry extends BufferGeometry {
        constructor(...args: any[]);
    }
    export class CylinderGeometry extends BufferGeometry {
        constructor(...args: any[]);
    }
    export class CapsuleGeometry extends BufferGeometry {
        constructor(...args: any[]);
    }
    export class ConeGeometry extends BufferGeometry {
        constructor(...args: any[]);
    }
    export class PlaneGeometry extends BufferGeometry {
        constructor(...args: any[]);
    }
    export class CircleGeometry extends BufferGeometry {
        constructor(...args: any[]);
    }
    export class RingGeometry extends BufferGeometry {
        constructor(...args: any[]);
    }
    export class TorusGeometry extends BufferGeometry {
        constructor(...args: any[]);
    }
    export class TorusKnotGeometry extends BufferGeometry {
        constructor(...args: any[]);
    }
    export class IcosahedronGeometry extends BufferGeometry {
        constructor(...args: any[]);
    }
    export class DodecahedronGeometry extends BufferGeometry {
        constructor(...args: any[]);
    }
    export class ExtrudeGeometry extends BufferGeometry {
        constructor(...args: any[]);
    }
    export class LatheGeometry extends BufferGeometry {
        constructor(...args: any[]);
    }
    export class BufferAttribute {
        constructor(...args: any[]);
        [key: string]: any;
    }
    export class Float32BufferAttribute extends BufferAttribute {
        constructor(...args: any[]);
    }
    export class Shape {
        constructor(...args: any[]);
        [key: string]: any;
    }
    export class Texture {
        constructor(...args: any[]);
        [key: string]: any;
    }
    export class CanvasTexture extends Texture {
        constructor(...args: any[]);
    }
    export class DirectionalLight extends Object3D {
        constructor(...args: any[]);
    }
    export class AmbientLight extends Object3D {
        constructor(...args: any[]);
    }
    export class HemisphereLight extends Object3D {
        constructor(...args: any[]);
    }
    export class PointLight extends Object3D {
        constructor(...args: any[]);
    }
    export class SpotLight extends Object3D {
        constructor(...args: any[]);
    }
    export class Fog {
        constructor(...args: any[]);
        [key: string]: any;
    }
    export class FogExp2 {
        constructor(...args: any[]);
        [key: string]: any;
    }
    export class PMREMGenerator {
        constructor(...args: any[]);
        [key: string]: any;
    }
    export class WebGLRenderer {
        constructor(...args: any[]);
        domElement: HTMLCanvasElement;
        [key: string]: any;
    }
    export class ObjectLoader {
        constructor(...args: any[]);
        [key: string]: any;
    }

    export const SRGBColorSpace: any;
    export const ACESFilmicToneMapping: any;
    export const PCFSoftShadowMap: any;
    export const DoubleSide: any;
    export const BackSide: any;
    export const FrontSide: any;
    export const AdditiveBlending: any;
    export const RepeatWrapping: any;
    export const ClampToEdgeWrapping: any;
    export const LinearFilter: any;
    export const LinearMipmapLinearFilter: any;
    export const NoToneMapping: any;
    export const MathUtils: Record<string, any>;
}

declare module 'three/examples/jsm/environments/RoomEnvironment.js' {
    import type { Scene } from 'three';

    export class RoomEnvironment extends Scene {
        constructor(...args: any[]);
        dispose(): void;
    }
}
